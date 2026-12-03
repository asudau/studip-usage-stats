<?php

namespace ElanEv\UsageStats;

use DBManager;
use Institute;
use SemClass;
use Semester;

/**
 * Reads the numbers for the dashboard and the configuration of the instance
 * (course classes, types, faculties).
 *
 * Numbers come either live from tools_activated (via Aggregator) or from a stored
 * snapshot (usage_stats_tools, usage_stats_depth). Both deliver the same columns.
 */
class StatsRepository
{
    /**
     * Rows that aggregate fewer courses than this are suppressed in the
     * breakdown by type, so that no single course can be identified.
     */
    public const MIN_CELL = 5;

    public const LIVE = 'live';

    /**
     * Course classes with their types, as configured in this instance.
     *
     * @return array<int, array{id: int, name: string, studygroup: bool, types: array<int, array{id: int, name: string}>}>
     */
    public function getClassesWithTypes(): array
    {
        $classes = [];
        foreach (SemClass::getClasses() as $class) {
            $types = [];
            foreach ($class->getSemTypes() as $type) {
                $types[] = ['id' => (int) $type['id'], 'name' => (string) $type['name']];
            }
            if (!$types) {
                continue;
            }
            $classes[] = [
                'id'         => (int) $class['id'],
                'name'       => (string) $class['name'],
                'studygroup' => (bool) $class['studygroup_mode'],
                'types'      => $types,
            ];
        }

        return $classes;
    }

    /**
     * Types preselected in the dashboard: the saved default, otherwise all types
     * of classes that are not study groups.
     *
     * @param array<int> $saved
     * @return array<int>
     */
    public function getDefaultTypeIds(array $saved): array
    {
        $all = [];
        foreach ($this->getClassesWithTypes() as $class) {
            foreach ($class['types'] as $type) {
                if (!$class['studygroup']) {
                    $all[] = $type['id'];
                }
            }
        }

        $saved = array_values(array_intersect(array_map('intval', $saved), $all));

        return $saved ?: $all;
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public function getFaculties(): array
    {
        return array_map(
            fn(Institute $faculty) => ['id' => $faculty->id, 'name' => (string) $faculty->name],
            Institute::findBySQL('Institut_id = fakultaets_id ORDER BY Name')
        );
    }

    /**
     * All semesters, newest first, each with its stored snapshot dates (newest first).
     *
     * @return array<int, array{id: string, name: string, beginn: int, current: bool, snapshots: string[]}>
     */
    public function getSemesters(): array
    {
        $dates = DBManager::get()->fetchGroupedPairs(
            "SELECT DISTINCT `semester_id`, `snapshot_date`
             FROM `usage_stats_depth`
             ORDER BY `snapshot_date` DESC"
        );
        $current = Semester::findCurrent();

        $result = [];
        foreach (Semester::getAll() as $semester) {
            $result[] = [
                'id'        => $semester->id,
                'name'      => (string) $semester->name,
                'beginn'    => (int) $semester->beginn,
                'current'   => $current && $current->id === $semester->id,
                'snapshots' => $dates[$semester->id] ?? [],
            ];
        }
        usort($result, fn($a, $b) => $b['beginn'] <=> $a['beginn']);

        return $result;
    }

    /**
     * All numbers of the dashboard for one filter selection.
     *
     * @param string $snapshot self::LIVE or a stored snapshot date (Y-m-d)
     * @param array<int> $type_ids
     */
    public function getDashboardData(
        string $semester_id,
        string $snapshot,
        array $type_ids,
        ?array $faculty_ids,
        bool $visible_only
    ): array {
        $semesters = $this->getSemesters();
        $index = array_search($semester_id, array_column($semesters, 'id'), true);
        if ($index === false || !$type_ids) {
            return ['empty' => true];
        }
        $semester = $semesters[$index];
        if ($snapshot !== self::LIVE && !in_array($snapshot, $semester['snapshots'], true)) {
            $snapshot = self::LIVE;
        }
        $previous = $semesters[$index + 1] ?? null;

        $filter = $this->buildFilter($type_ids, $faculty_ids, $visible_only);
        $db = DBManager::get();

        // Totals per tool
        [$from, $params] = $this->source('tools', $semester['id'], $snapshot);
        $tools = $db->fetchAll(
            "SELECT `tool`,
                    SUM(`courses_total`) AS total,
                    SUM(`courses_activated`) AS activated,
                    SUM(`courses_default_on`) AS default_on,
                    SUM(`courses_default_on_activated`) AS default_on_activated,
                    SUM(`courses_hidden`) AS hidden,
                    SUM(`courses_renamed`) AS renamed
             FROM {$from} AS t
             WHERE {$filter['sql']}
             GROUP BY `tool`",
            $params + $filter['params']
        );

        // Tool × course type
        $matrix = $db->fetchAll(
            "SELECT `sem_type_id` AS type_id, `tool`,
                    SUM(`courses_total`) AS total,
                    SUM(`courses_activated`) AS activated
             FROM {$from} AS t
             WHERE {$filter['sql']}
             GROUP BY `sem_type_id`, `tool`",
            $params + $filter['params']
        );

        // Previous semester: its latest snapshot (closest to how it really was), otherwise live
        $previous_rates = [];
        if ($previous) {
            [$prev_from, $prev_params] = $this->source(
                'tools',
                $previous['id'],
                $previous['snapshots'][0] ?? self::LIVE
            );
            $previous_rates = $db->fetchPairs(
                "SELECT `tool`, SUM(`courses_activated`) / NULLIF(SUM(`courses_total`), 0)
                 FROM {$prev_from} AS t
                 WHERE {$filter['sql']}
                 GROUP BY `tool`",
                $prev_params + $filter['params']
            );
        }

        // Distribution of the number of tools per course
        [$depth_from, $depth_params] = $this->source('depth', $semester['id'], $snapshot);
        $depth = $db->fetchPairs(
            "SELECT `tool_count`, SUM(`courses`)
             FROM {$depth_from} AS t
             WHERE {$filter['sql']}
             GROUP BY `tool_count`
             ORDER BY `tool_count`",
            $depth_params + $filter['params']
        );

        $course_count = array_sum($depth);

        return [
            'empty'           => $course_count === 0,
            'min_cell'        => self::MIN_CELL,
            'semester'        => ['id' => $semester['id'], 'name' => $semester['name']],
            'live'            => $snapshot === self::LIVE,
            'snapshot_date'   => $snapshot === self::LIVE ? date('Y-m-d') : $snapshot,
            'generated_at'    => date('c'),
            'previous'        => $previous ? [
                'id'   => $previous['id'],
                'name' => $previous['name'],
                'live' => !$previous['snapshots'],
            ] : null,
            'course_count'    => $course_count,
            'depth'           => array_map(
                fn($count, $courses) => ['tool_count' => (int) $count, 'courses' => (int) $courses],
                array_keys($depth),
                array_values($depth)
            ),
            'tools'           => array_map(fn($row) => [
                'tool'                 => $row['tool'],
                'name'                 => ToolNames::get($row['tool']),
                'total'                => (int) $row['total'],
                'activated'            => (int) $row['activated'],
                'default_on'           => (int) $row['default_on'],
                'default_on_activated' => (int) $row['default_on_activated'],
                'hidden'               => (int) $row['hidden'],
                'renamed'              => (int) $row['renamed'],
                'previous_rate'        => isset($previous_rates[$row['tool']])
                    ? (float) $previous_rates[$row['tool']]
                    : null,
            ], $tools),
            'matrix'          => array_map(fn($row) => [
                'type_id'   => (int) $row['type_id'],
                'tool'      => $row['tool'],
                'total'     => (int) $row['total'],
                'activated' => $row['total'] >= self::MIN_CELL ? (int) $row['activated'] : null,
            ], $matrix),
        ];
    }

    /**
     * Rows of one snapshot for the CSV export, one per tool.
     */
    public function getExportRows(array $data): array
    {
        $rows = [];
        foreach ($data['tools'] ?? [] as $tool) {
            $rows[] = [
                $data['semester']['name'],
                $data['live'] ? 'live ' . $data['snapshot_date'] : $data['snapshot_date'],
                $tool['name'],
                $tool['total'],
                $tool['activated'],
                $tool['default_on'],
                $tool['default_on_activated'],
                $tool['hidden'],
                $tool['renamed'],
            ];
        }

        return $rows;
    }

    /**
     * Activation per tool for every semester from $from_id to $to_id.
     *
     * Current and future semesters are computed live. Past semesters use their latest
     * snapshot; without one they are computed live as well, i.e. from today's state of
     * their courses (tools switched off since then are missing).
     *
     * @param array<int> $type_ids
     */
    public function getTrendData(
        string $from_id,
        string $to_id,
        array $type_ids,
        ?array $faculty_ids,
        bool $visible_only
    ): array {
        $all = array_reverse($this->getSemesters());
        $ids = array_column($all, 'id');
        $from = array_search($from_id, $ids, true);
        $to = array_search($to_id, $ids, true);
        if ($from === false || $to === false || !$type_ids) {
            return ['semesters' => [], 'rows' => []];
        }
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $range = array_slice($all, $from, $to - $from + 1);

        $current = Semester::findCurrent();
        $now_beginn = $current ? (int) $current->beginn : time();

        $live_ids = [];
        $snapshots = [];
        foreach ($range as $semester) {
            if ($semester['beginn'] >= $now_beginn || !$semester['snapshots']) {
                $live_ids[] = $semester['id'];
            } else {
                $snapshots[$semester['id']] = $semester['snapshots'][0];
            }
        }

        $filter = $this->buildFilter($type_ids, $faculty_ids, $visible_only);
        $db = DBManager::get();
        $rows = [];

        if ($snapshots) {
            $conditions = [];
            $params = $filter['params'];
            $i = 0;
            foreach ($snapshots as $semester_id => $date) {
                $conditions[] = "(`semester_id` = :s{$i} AND `snapshot_date` = :d{$i})";
                $params[":s{$i}"] = $semester_id;
                $params[":d{$i}"] = $date;
                $i++;
            }
            $rows = $db->fetchAll(
                "SELECT `semester_id`, `tool`,
                        SUM(`courses_total`) AS total, SUM(`courses_activated`) AS activated
                 FROM `usage_stats_tools`
                 WHERE (" . implode(' OR ', $conditions) . ") AND {$filter['sql']}
                 GROUP BY `semester_id`, `tool`",
                $params
            );
        }

        if ($live_ids) {
            $rows = array_merge($rows, $db->fetchAll(
                "SELECT `semester_id`, `tool`,
                        SUM(`courses_total`) AS total, SUM(`courses_activated`) AS activated
                 FROM (" . Aggregator::toolsQuery() . ") AS t
                 WHERE {$filter['sql']}
                 GROUP BY `semester_id`, `tool`",
                Aggregator::getParameters($live_ids) + $filter['params']
            ));
        }

        return [
            'semesters' => array_map(fn($semester) => [
                'id'       => $semester['id'],
                'name'     => $semester['name'],
                'source'   => isset($snapshots[$semester['id']]) ? 'snapshot' : 'live',
                'snapshot' => $snapshots[$semester['id']] ?? null,
                'past'     => $semester['beginn'] < $now_beginn,
            ], $range),
            'rows'      => array_map(fn($row) => [
                'semester_id' => $row['semester_id'],
                'tool'        => $row['tool'],
                'total'       => (int) $row['total'],
                'activated'   => (int) $row['activated'],
            ], $rows),
        ];
    }

    /**
     * Derived table with the rows of one semester, live or from a snapshot.
     *
     * @param string $kind 'tools' or 'depth'
     * @return array{0: string, 1: array} SQL (in parentheses) and its parameters
     */
    private function source(string $kind, string $semester_id, string $snapshot): array
    {
        if ($snapshot === self::LIVE) {
            $query = $kind === 'tools' ? Aggregator::toolsQuery() : Aggregator::depthQuery();
            return ['(' . $query . ')', Aggregator::getParameters([$semester_id])];
        }

        $table = $kind === 'tools' ? 'usage_stats_tools' : 'usage_stats_depth';
        return [
            "(SELECT * FROM `{$table}` WHERE `semester_id` = :semester_id AND `snapshot_date` = :snapshot_date)",
            [':semester_id' => $semester_id, ':snapshot_date' => $snapshot],
        ];
    }

    /**
     * @param array<int> $type_ids
     * @return array{sql: string, params: array}
     */
    private function buildFilter(array $type_ids, ?array $faculty_ids, bool $visible_only): array
    {
        $sql = '`sem_type_id` IN (:type_ids)';
        $params = [':type_ids' => array_map('intval', $type_ids)];

        if ($faculty_ids !== null) {
            // an empty selection must match nothing
            $sql .= ' AND `faculty_id` IN (:faculty_ids)';
            $params[':faculty_ids'] = $faculty_ids ?: ['-'];
        }
        if ($visible_only) {
            $sql .= ' AND `visible` = 1';
        }

        return ['sql' => $sql, 'params' => $params];
    }
}
