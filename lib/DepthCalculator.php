<?php

namespace ElanEv\UsageStats;

use DBManager;
use Semester;

/**
 * Computes the usage depth ("Nutzungstiefe") per tool, live from the tool tables.
 *
 * For every course of the selection and every tool the highest stage is determined:
 *   none  tool not activated
 *   A     activated, nothing provided
 *   B     provided by lecturers
 *   C1    reached at least one student
 *   C2    reached in breadth
 *   D     intensive use
 *   nm    provided, but student use is not measurable (LTI, ILIAS)
 * Tools that are a pure offer use O1/O2/O3 (depth of the offer) instead of B to D.
 *
 * The criteria follow docs/messkriterien.md. Stages C2 and D need at least
 * MIN_STUDENTS students in the course, like all quotas over students.
 */
class DepthCalculator
{
    public const MIN_STUDENTS = 5;

    private const STUDENT = "('autor', 'user')";
    private const TEACHER = "('dozent', 'tutor')";

    /**
     * Tools of the depth view: key => [plugin class name, label, kind].
     * kind: usage (offer + use), offer (pure offer), groups (participants).
     */
    public const TOOLS = [
        'files'        => ['CoreDocuments', 'Dateien', 'usage'],
        'forum'        => ['CoreForum', 'Forum', 'usage'],
        'courseware'   => ['CoursewareModule', 'Courseware', 'usage'],
        'vips'         => ['VipsModule', 'Aufgaben', 'usage'],
        'blubber'      => ['Blubber', 'Blubber', 'usage'],
        'wiki'         => ['CoreWiki', 'Wiki', 'usage'],
        'consultation' => ['ConsultationModule', 'Terminvergabe', 'usage'],
        'feedback'     => ['FeedbackModule', 'Feedback', 'usage'],
        'lti'          => ['LtiToolModule', 'LTI-Tools', 'usage'],
        'ilias'        => ['IliasInterfaceModule', 'ILIAS', 'usage'],
        'schedule'     => ['CoreSchedule', 'Ablaufplan', 'offer'],
        'scm'          => ['CoreScm', 'Informationen', 'offer'],
        'gradebook'    => ['GradebookModule', 'Gradebook', 'offer'],
        'participants' => ['CoreParticipants', 'Teilnehmende', 'groups'],
    ];

    private const ORDER = ['none' => 0, 'A' => 1, 'B' => 2, 'nm' => 2, 'C1' => 3, 'C2' => 4, 'D' => 5,
                           'O1' => 2, 'O2' => 3, 'O3' => 4];

    /** @var string[] */
    private array $ids = [];
    /** @var array<string, int> course id => number of students */
    private array $students = [];
    /** @var array<string, array{type_id: int, faculty_id: string}> */
    private array $meta = [];
    /** @var array<string, array<string, bool>> plugin class name => set of course ids */
    private array $activated = [];
    private Semester $semester;

    /**
     * @param array<int> $type_ids
     */
    public function __construct(Semester $semester, array $type_ids, ?array $faculty_ids, bool $visible_only)
    {
        $this->semester = $semester;
        $this->loadCourses($type_ids, $faculty_ids, $visible_only);
    }

    public function getCourseCount(): int
    {
        return count($this->ids);
    }

    /**
     * Date types that count as sessions ($TERMIN_TYP entries with "sitzung").
     *
     * @return int[]
     */
    public static function getSessionTypes(): array
    {
        $types = [];
        foreach ($GLOBALS['TERMIN_TYP'] ?? [] as $id => $type) {
            if (!empty($type['sitzung'])) {
                $types[] = (int) $id;
            }
        }
        return $types ?: [1];
    }

    /** @return string[] */
    public function getCourseIds(): array
    {
        return $this->ids;
    }

    /** @return array<string, int> course id => number of students */
    public function getStudents(): array
    {
        return $this->students;
    }

    public function getSemester(): Semester
    {
        return $this->semester;
    }

    public function isActivated(string $key, string $course_id): bool
    {
        return isset($this->activated[self::TOOLS[$key][0]][$course_id]);
    }

    /**
     * Stage per course for one tool, including none and A; courses excluded from
     * the tool (e.g. schedule without sessions) are left out.
     *
     * @return array<string, string>
     */
    public function getStages(string $key): array
    {
        $stages = $this->ids ? $this->stagesFor($key) : [];
        $excluded = $stages['_excluded'] ?? [];
        unset($stages['_excluded']);

        $result = [];
        foreach ($this->ids as $id) {
            if (isset($excluded[$id])) {
                continue;
            }
            $result[$id] = $this->isActivated($key, $id) ? ($stages[$id] ?? 'A') : 'none';
        }
        return $result;
    }

    /**
     * Stage distribution per course type or faculty. Rows with fewer than
     * StatsRepository::MIN_CELL courses carry no distribution.
     *
     * @param array<string, string> $stages from getStages()
     * @param array<int|string, string> $names group id => display name
     * @param string $by 'type_id' or 'faculty_id'
     */
    public function compare(array $stages, string $by, array $names): array
    {
        $groups = [];
        foreach ($stages as $id => $stage) {
            $group = $this->meta[$id][$by];
            $groups[$group][$stage] = ($groups[$group][$stage] ?? 0) + 1;
        }
        $rows = [];
        foreach ($groups as $group => $dist) {
            $n = array_sum($dist);
            $rows[] = [
                'name' => $names[$group] ?? ($by === 'faculty_id' ? _('ohne Fakultät') : (string) $group),
                'n'    => $n,
                'dist' => $n >= StatsRepository::MIN_CELL ? $dist : null,
            ];
        }
        usort($rows, fn($a, $b) => $b['n'] <=> $a['n']);
        return $rows;
    }

    /**
     * Lecture period plus 4 weeks, as unix timestamps.
     *
     * @return int[]
     */
    public function getActivityWindow(): array
    {
        return $this->activityWindow();
    }

    /**
     * Tools of the depth view that are enabled in this instance, in display order.
     *
     * @return array<int, array{key: string, name: string, kind: string}>
     */
    public static function getAvailableTools(): array
    {
        $enabled = array_flip(Aggregator::getTools());
        $tools = [];
        foreach (self::TOOLS as $key => [$classname, $label, $kind]) {
            if (isset($enabled[$classname])) {
                $tools[] = ['key' => $key, 'name' => $label, 'kind' => $kind];
            }
        }
        return $tools;
    }

    /**
     * Distribution of the stages for all tools, as counts of courses.
     */
    public function getOverview(): array
    {
        $tools = [];
        foreach (self::getAvailableTools() as $tool) {
            if ($tool['kind'] !== 'groups') {
                $tools[] = $this->getToolOverview($tool['key']);
            }
        }
        return $tools;
    }

    /**
     * Distribution of the stages for one tool, as counts of courses.
     */
    public function getToolOverview(string $key): ?array
    {
        if (!isset(self::TOOLS[$key]) || self::TOOLS[$key][2] === 'groups') {
            return null;
        }
        [$classname, $label, $kind] = self::TOOLS[$key];

        $stages = $this->ids ? $this->stagesFor($key) : [];
        $excluded = $stages['_excluded'] ?? [];
        unset($stages['_excluded']);

        $dist = $kind === 'offer'
            ? ['none' => 0, 'A' => 0, 'O1' => 0, 'O2' => 0, 'O3' => 0]
            : ['none' => 0, 'A' => 0, 'B' => 0, 'nm' => 0, 'C1' => 0, 'C2' => 0, 'D' => 0];

        foreach ($this->ids as $id) {
            if (isset($excluded[$id])) {
                continue;
            }
            if (!isset($this->activated[$classname][$id])) {
                $dist['none']++;
            } else {
                $dist[$stages[$id] ?? 'A']++;
            }
        }

        return [
            'key'      => $key,
            'name'     => $label,
            'kind'     => $kind,
            'total'    => array_sum($dist),
            'excluded' => count($excluded),
            'dist'     => $dist,
        ];
    }

    /**
     * Stage per course for one tool; courses without an entry are at stage A (if activated).
     */
    private function stagesFor(string $key): array
    {
        return match ($key) {
            'files'        => $this->files(),
            'forum'        => $this->forum(),
            'courseware'   => $this->courseware(),
            'vips'         => $this->vips(),
            'blubber'      => $this->blubber(),
            'wiki'         => $this->wiki(),
            'consultation' => $this->consultation(),
            'feedback'     => $this->feedback(),
            'lti'          => $this->lti(),
            'ilias'        => $this->ilias(),
            'schedule'     => $this->schedule(),
            'scm'          => $this->scm(),
            'gradebook'    => $this->gradebook(),
            default        => [],
        };
    }

    /**
     * Group figures for the participants tool.
     */
    public function getGroups(): array
    {
        if (!$this->ids) {
            return ['courses' => 0, 'with_groups' => 0, 'with_selfassign' => 0, 'with_size' => 0];
        }
        $row = DBManager::get()->fetchOne(
            "SELECT COUNT(*) AS with_groups, SUM(selfassign > 0) AS with_selfassign, SUM(sized > 0) AS with_size
             FROM (
                 SELECT `range_id`, MAX(`selfassign`) AS selfassign, MAX(`size`) AS sized
                 FROM `statusgruppen`
                 WHERE `range_id` IN (:ids)
                 GROUP BY `range_id`
             ) AS g",
            [':ids' => $this->ids]
        );

        return [
            'courses'         => count($this->ids),
            'with_groups'     => (int) $row['with_groups'],
            'with_selfassign' => (int) $row['with_selfassign'],
            'with_size'       => (int) $row['with_size'],
        ];
    }

    // ------------------------------------------------------------------
    // Courses of the selection
    // ------------------------------------------------------------------

    private function loadCourses(array $type_ids, ?array $faculty_ids, bool $visible_only): void
    {
        if (!$type_ids) {
            return;
        }
        $sql = "SELECT s.`Seminar_id` AS id, s.`status` AS type_id,
                       COALESCE(inst.`fakultaets_id`, '') AS faculty_id,
                       (SELECT COUNT(*) FROM `seminar_user` AS su
                        WHERE su.`Seminar_id` = s.`Seminar_id` AND su.`status` IN " . self::STUDENT . ") AS students
                FROM `semester_courses` AS sc
                JOIN `seminare` AS s ON s.`Seminar_id` = sc.`course_id`
                LEFT JOIN `Institute` AS inst ON inst.`Institut_id` = s.`Institut_id`
                WHERE sc.`semester_id` = :semester_id
                  AND s.`status` IN (:types)";
        $params = [':semester_id' => $this->semester->id, ':types' => array_map('intval', $type_ids)];
        if ($faculty_ids !== null) {
            if (!$faculty_ids) {
                return;
            }
            $sql .= " AND COALESCE(inst.`fakultaets_id`, '') IN (:faculty_ids)";
            $params[':faculty_ids'] = $faculty_ids;
        }
        if ($visible_only) {
            $sql .= ' AND s.`visible` = 1';
        }

        foreach (DBManager::get()->fetchAll($sql, $params) as $row) {
            $this->students[$row['id']] = (int) $row['students'];
            $this->meta[$row['id']] = ['type_id' => (int) $row['type_id'], 'faculty_id' => $row['faculty_id']];
        }
        $this->ids = array_keys($this->students);
        if (!$this->ids) {
            return;
        }

        $rows = DBManager::get()->fetchAll(
            "SELECT ta.`range_id`, p.`pluginclassname`
             FROM `tools_activated` AS ta
             JOIN `plugins` AS p ON p.`pluginid` = ta.`plugin_id`
             WHERE ta.`range_id` IN (:ids)",
            [':ids' => $this->ids]
        );
        foreach ($rows as $row) {
            $this->activated[$row['pluginclassname']][$row['range_id']] = true;
        }
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function pairs(string $sql, array $params = []): array
    {
        return DBManager::get()->fetchPairs($sql, [':ids' => $this->ids] + $params);
    }

    private function rows(string $sql, array $params = []): array
    {
        return DBManager::get()->fetchAll($sql, [':ids' => $this->ids] + $params);
    }

    /** Join condition: person $user is a student of course $course. */
    private static function isStudent(string $course, string $user, string $alias = 'su'): string
    {
        return "JOIN `seminar_user` AS {$alias} ON {$alias}.`Seminar_id` = {$course}
                AND {$alias}.`user_id` = {$user} AND {$alias}.`status` IN " . self::STUDENT;
    }

    private static function isTeacher(string $course, string $user, string $alias = 'su'): string
    {
        return "JOIN `seminar_user` AS {$alias} ON {$alias}.`Seminar_id` = {$course}
                AND {$alias}.`user_id` = {$user} AND {$alias}.`status` IN " . self::TEACHER;
    }

    /** Text length without HTML tags, as SQL expression. */
    private static function textLength(string $column): string
    {
        return "CHAR_LENGTH(REGEXP_REPLACE(COALESCE({$column}, ''), '<[^>]*>', ''))";
    }

    private function share(string $id, int $count): float
    {
        return $this->students[$id] > 0 ? $count / $this->students[$id] : 0.0;
    }

    private function quotaAllowed(string $id): bool
    {
        return $this->students[$id] >= self::MIN_STUDENTS;
    }

    private static function max(?string $a, ?string $b): ?string
    {
        if ($a === null) {
            return $b;
        }
        if ($b === null) {
            return $a;
        }
        return self::ORDER[$b] > self::ORDER[$a] ? $b : $a;
    }

    /** Lecture period plus 4 weeks, as unix timestamps. */
    private function activityWindow(): array
    {
        $start = (int) ($this->semester->vorles_beginn ?: $this->semester->beginn);
        $end = (int) ($this->semester->vorles_ende ?: $this->semester->ende) + 28 * 86400;
        return [$start, $end];
    }

    /**
     * Stages for tools where only writing is measurable (wiki, blubber):
     * B teacher activity, C1 one student, C2 share of writing students, D share active in 3 weeks.
     *
     * @param string $events SQL returning cid, user_id, t (timestamp) per activity
     * @param array<string, bool> $provided courses where lecturers provided content
     */
    private function writingStages(string $events, array $provided, float $threshold): array
    {
        [$start, $end] = $this->activityWindow();
        $rows = $this->rows(
            "SELECT e.cid, e.user_id,
                    COUNT(DISTINCT CASE WHEN e.t BETWEEN :start AND :end
                          THEN FLOOR((e.t - :start) / 604800) END) AS weeks
             FROM ({$events}) AS e
             " . self::isStudent('e.cid', 'e.user_id') . "
             GROUP BY e.cid, e.user_id",
            [':start' => $start, ':end' => $end]
        );

        $writers = [];
        $active3 = [];
        foreach ($rows as $row) {
            $writers[$row['cid']] = ($writers[$row['cid']] ?? 0) + 1;
            if ($row['weeks'] >= 3) {
                $active3[$row['cid']] = ($active3[$row['cid']] ?? 0) + 1;
            }
        }

        $stages = [];
        foreach ($this->ids as $id) {
            $stage = isset($provided[$id]) ? 'B' : null;
            if (!empty($writers[$id])) {
                $stage = 'C1';
                if ($this->quotaAllowed($id) && $this->share($id, $writers[$id]) >= $threshold) {
                    $stage = 'C2';
                    if ($this->share($id, $active3[$id] ?? 0) >= $threshold) {
                        $stage = 'D';
                    }
                }
            }
            if ($stage) {
                $stages[$id] = $stage;
            }
        }
        return $stages;
    }

    // ------------------------------------------------------------------
    // Tools
    // ------------------------------------------------------------------

    private function files(): array
    {
        $rows = $this->rows(
            "SELECT fo.`range_id` AS cid,
                    SUM(su.`status` IN " . self::TEACHER . ") AS teacher_files,
                    SUM(su.`status` IN " . self::STUDENT . ") AS student_files,
                    SUM(fr.`downloads`) AS downloads
             FROM `file_refs` AS fr
             JOIN `folders` AS fo ON fo.`id` = fr.`folder_id`
             LEFT JOIN `seminar_user` AS su ON su.`Seminar_id` = fo.`range_id` AND su.`user_id` = fr.`user_id`
             WHERE fo.`range_type` = 'course' AND fo.`range_id` IN (:ids)
             GROUP BY fo.`range_id`"
        );
        $stages = [];
        foreach ($rows as $row) {
            $stage = $row['teacher_files'] > 0 ? 'B' : null;
            if ($row['downloads'] > 0 || $row['student_files'] > 0) {
                $stage = 'C1';
            }
            if ($stage) {
                $stages[$row['cid']] = $stage;
            }
        }
        return $stages;
    }

    private function forum(): array
    {
        $topic_course = "JOIN `forum_topics` AS t ON t.`topic_id` = d.`topic_id`";

        $provided = $this->pairs(
            "SELECT t.`range_id`, 1 FROM `forum_discussions` AS d {$topic_course}
             " . self::isTeacher('t.`range_id`', 'd.`user_id`') . "
             WHERE t.`range_id` IN (:ids) GROUP BY t.`range_id`"
        ) + $this->pairs(
            "SELECT `range_id`, 1 FROM `forum_categories` WHERE `range_id` IN (:ids) GROUP BY `range_id`"
        ) + $this->pairs(
            // Topics created by hand: not from the schedule, and not opened together with a student's discussion
            "SELECT t.`range_id`, 1
             FROM `forum_topics` AS t
             LEFT JOIN `forum_topics_issues` AS i ON i.`topic_id` = t.`topic_id`
             WHERE t.`range_id` IN (:ids) AND i.`topic_id` IS NULL
               AND NOT EXISTS (
                   SELECT 1 FROM `forum_discussions` AS d
                   " . self::isStudent('t.`range_id`', 'd.`user_id`') . "
                   WHERE d.`topic_id` = t.`topic_id`
                     AND d.`mkdate` = (SELECT MIN(d2.`mkdate`) FROM `forum_discussions` AS d2
                                       WHERE d2.`topic_id` = t.`topic_id`)
               )
             GROUP BY t.`range_id`"
        );

        $discussions = $this->pairs(
            "SELECT t.`range_id`, COUNT(*) FROM `forum_discussions` AS d {$topic_course}
             WHERE t.`range_id` IN (:ids) GROUP BY t.`range_id`"
        );

        $readers = $this->rows(
            "SELECT t.`range_id` AS cid, r.`user_id`, COUNT(DISTINCT r.`discussion_id`) AS n
             FROM `forum_posting_reads` AS r
             JOIN `forum_discussions` AS d ON d.`discussion_id` = r.`discussion_id`
             {$topic_course}
             " . self::isStudent('t.`range_id`', 'r.`user_id`') . "
             WHERE t.`range_id` IN (:ids)
             GROUP BY t.`range_id`, r.`user_id`"
        );
        $writers = $this->rows(
            "SELECT DISTINCT p.`range_id` AS cid, p.`user_id`
             FROM `forum_postings` AS p
             " . self::isStudent('p.`range_id`', 'p.`user_id`') . "
             WHERE p.`range_id` IN (:ids)"
        );

        $active = [];
        $deep_readers = [];
        $writer_count = [];
        foreach ($readers as $row) {
            $active[$row['cid']][$row['user_id']] = true;
            $total = (int) ($discussions[$row['cid']] ?? 0);
            if ($total > 0 && $row['n'] >= 0.5 * $total) {
                $deep_readers[$row['cid']] = ($deep_readers[$row['cid']] ?? 0) + 1;
            }
        }
        foreach ($writers as $row) {
            $active[$row['cid']][$row['user_id']] = true;
            $writer_count[$row['cid']] = ($writer_count[$row['cid']] ?? 0) + 1;
        }

        $stages = [];
        foreach ($this->ids as $id) {
            $stage = isset($provided[$id]) ? 'B' : null;
            $n_active = count($active[$id] ?? []);
            if ($n_active > 0) {
                $stage = 'C1';
                if ($this->quotaAllowed($id) && $this->share($id, $n_active) >= 0.5) {
                    $stage = 'C2';
                }
                if ($this->quotaAllowed($id) && ($discussions[$id] ?? 0) >= 3
                    && ($this->share($id, $deep_readers[$id] ?? 0) >= 0.5
                        || $this->share($id, $writer_count[$id] ?? 0) >= 0.25)
                ) {
                    $stage = 'D';
                }
            }
            if ($stage) {
                $stages[$id] = $stage;
            }
        }
        return $stages;
    }

    private function courseware(): array
    {
        $blocks = "FROM `cw_structural_elements` AS e
                   JOIN `cw_containers` AS c ON c.`structural_element_id` = e.`id`
                   JOIN `cw_blocks` AS b ON b.`container_id` = c.`id`
                   WHERE e.`range_type` = 'course' AND e.`range_id` IN (:ids) AND b.`block_type` <> 'error'";

        $provided = $this->pairs("SELECT e.`range_id`, COUNT(*) {$blocks} GROUP BY e.`range_id`");

        $viewers = $this->pairs(
            "SELECT e.`range_id`, COUNT(DISTINCT p.`user_id`)
             FROM `cw_structural_elements` AS e
             JOIN `cw_containers` AS c ON c.`structural_element_id` = e.`id`
             JOIN `cw_blocks` AS b ON b.`container_id` = c.`id`
             JOIN `cw_user_progresses` AS p ON p.`block_id` = b.`id`
             " . self::isStudent('e.`range_id`', 'p.`user_id`') . "
             WHERE e.`range_type` = 'course' AND e.`range_id` IN (:ids) AND b.`block_type` <> 'error'
             GROUP BY e.`range_id`"
        );

        // Per learning material (unit): students who saw at least half of its blocks
        $per_unit = $this->rows(
            "WITH RECURSIVE tree AS (
                 SELECT u.`range_id` AS cid, u.`structural_element_id` AS root, u.`structural_element_id` AS id
                 FROM `cw_units` AS u
                 WHERE u.`range_type` = 'course' AND u.`range_id` IN (:ids)
                 UNION ALL
                 SELECT t.cid, t.root, e.`id`
                 FROM `cw_structural_elements` AS e
                 JOIN tree AS t ON e.`parent_id` = t.id
             ),
             unit_blocks AS (
                 SELECT t.cid, t.root, b.`id` AS bid
                 FROM tree AS t
                 JOIN `cw_containers` AS c ON c.`structural_element_id` = t.id
                 JOIN `cw_blocks` AS b ON b.`container_id` = c.`id`
                 WHERE b.`block_type` <> 'error'
             ),
             unit_size AS (
                 SELECT cid, root, COUNT(*) AS n FROM unit_blocks GROUP BY cid, root
             ),
             seen AS (
                 SELECT ub.cid, ub.root, p.`user_id`, COUNT(*) AS v
                 FROM unit_blocks AS ub
                 JOIN `cw_user_progresses` AS p ON p.`block_id` = ub.bid
                 " . self::isStudent('ub.cid', 'p.`user_id`') . "
                 GROUP BY ub.cid, ub.root, p.`user_id`
             )
             SELECT s.cid, s.root, SUM(s.v >= 0.5 * us.n) AS half
             FROM seen AS s
             JOIN unit_size AS us ON us.cid = s.cid AND us.root = s.root
             GROUP BY s.cid, s.root"
        );
        $best_unit = [];
        foreach ($per_unit as $row) {
            $best_unit[$row['cid']] = max($best_unit[$row['cid']] ?? 0, (int) $row['half']);
        }

        $stages = [];
        foreach ($this->ids as $id) {
            $stage = isset($provided[$id]) ? 'B' : null;
            if (!empty($viewers[$id])) {
                $stage = 'C1';
                if ($this->quotaAllowed($id) && $this->share($id, (int) $viewers[$id]) >= 0.5) {
                    $stage = 'C2';
                    if ($this->share($id, $best_unit[$id] ?? 0) >= 0.5) {
                        $stage = 'D';
                    }
                }
            }
            if ($stage) {
                $stages[$id] = $stage;
            }
        }
        return $stages;
    }

    private function vips(): array
    {
        $sheets = $this->rows(
            "SELECT a.`range_id` AS cid, a.`id`, a.`type`
             FROM `etask_assignments` AS a
             LEFT JOIN `etask_blocks` AS bl ON bl.`id` = a.`block_id`
             WHERE a.`range_type` = 'course' AND a.`range_id` IN (:ids)
               AND a.`active` = 1 AND a.`start` <= UNIX_TIMESTAMP()
               AND (a.`block_id` IS NULL OR bl.`visible` = 1)
               AND EXISTS (SELECT 1 FROM `etask_test_tasks` AS tt WHERE tt.`test_id` = a.`test_id`)"
        );
        if (!$sheets) {
            return [];
        }
        $sheet_type = [];
        $sheets_per = [];
        foreach ($sheets as $row) {
            $sheet_type[$row['id']] = $row['type'];
            $sheets_per[$row['cid']][$row['type']] = ($sheets_per[$row['cid']][$row['type']] ?? 0) + 1;
        }

        $responses = DBManager::get()->fetchAll(
            "SELECT DISTINCT a.`range_id` AS cid, a.`id` AS aid, r.`user_id`
             FROM `etask_responses` AS r
             JOIN `etask_assignments` AS a ON a.`id` = r.`assignment_id`
             " . self::isStudent('a.`range_id`', 'r.`user_id`') . "
             WHERE a.`id` IN (:sheets)",
            [':sheets' => array_keys($sheet_type)]
        );
        // per course and type: student => number of sheets with a response
        $done = [];
        foreach ($responses as $row) {
            $type = $sheet_type[$row['aid']];
            $done[$row['cid']][$type][$row['user_id']] = ($done[$row['cid']][$type][$row['user_id']] ?? 0) + 1;
        }

        $stages = [];
        foreach ($sheets_per as $id => $types) {
            $best = 'B';
            foreach ($types as $type => $count) {
                $students = $done[$id][$type] ?? [];
                if (!$students) {
                    continue;
                }
                $stage = 'C1';
                if ($this->quotaAllowed($id) && $this->share($id, count($students)) >= 0.5) {
                    $stage = 'C2';
                    if ($type !== 'exam' && $count >= 3) {
                        $deep = count(array_filter($students, fn($n) => $n >= 0.5 * $count));
                        if ($this->share($id, $deep) >= 0.5) {
                            $stage = 'D';
                        }
                    }
                }
                $best = self::max($best, $stage);
            }
            $stages[$id] = $best;
        }
        return $stages;
    }

    private function blubber(): array
    {
        $events = "SELECT t.`context_id` AS cid, c.`user_id`, c.`mkdate` AS t
                   FROM `blubber_comments` AS c
                   JOIN `blubber_threads` AS t ON t.`thread_id` = c.`thread_id`
                   WHERE t.`context_type` = 'course' AND t.`context_id` IN (:ids) AND c.`external_contact` = 0
                   UNION ALL
                   SELECT t.`context_id`, t.`user_id`, t.`mkdate`
                   FROM `blubber_threads` AS t
                   WHERE t.`context_type` = 'course' AND t.`context_id` IN (:ids)
                     AND t.`external_contact` = 0 AND COALESCE(t.`content`, '') <> ''";
        $provided = $this->pairs(
            "SELECT e.cid, 1 FROM ({$events}) AS e " . self::isTeacher('e.cid', 'e.user_id') . " GROUP BY e.cid"
        );
        return $this->writingStages($events, $provided, 0.25);
    }

    private function wiki(): array
    {
        $events = "SELECT p.`range_id` AS cid, p.`user_id`, p.`chdate` AS t, p.`page_id`
                   FROM `wiki_pages` AS p WHERE p.`range_id` IN (:ids)
                   UNION ALL
                   SELECT p.`range_id`, v.`user_id`, v.`mkdate`, p.`page_id`
                   FROM `wiki_versions` AS v JOIN `wiki_pages` AS p ON p.`page_id` = v.`page_id`
                   WHERE p.`range_id` IN (:ids)";
        $provided = $this->pairs(
            "SELECT e.cid, 1
             FROM ({$events}) AS e
             " . self::isTeacher('e.cid', 'e.user_id') . "
             JOIN `wiki_pages` AS wp ON wp.`page_id` = e.page_id
             WHERE " . self::textLength('wp.`content`') . " >= 200
             GROUP BY e.cid"
        );
        return $this->writingStages($events, $provided, 0.5);
    }

    private function consultation(): array
    {
        $offered = $this->pairs(
            "SELECT b.`range_id`, COUNT(*)
             FROM `consultation_blocks` AS b
             JOIN `consultation_slots` AS s ON s.`block_id` = b.`block_id`
             WHERE b.`range_type` = 'course' AND b.`range_id` IN (:ids)
             GROUP BY b.`range_id`"
        );
        $bookings = $this->rows(
            "SELECT b.`range_id` AS cid, COUNT(*) AS bookings, COUNT(DISTINCT bk.`user_id`) AS persons
             FROM `consultation_bookings` AS bk
             JOIN `consultation_slots` AS s ON s.`slot_id` = bk.`slot_id`
             JOIN `consultation_blocks` AS b ON b.`block_id` = s.`block_id`
             " . self::isStudent('b.`range_id`', 'bk.`user_id`') . "
             WHERE b.`range_type` = 'course' AND b.`range_id` IN (:ids)
               AND s.`start_time` BETWEEN :start AND :end
             GROUP BY b.`range_id`",
            [':start' => (int) $this->semester->beginn, ':end' => (int) $this->semester->ende]
        );
        $stages = array_fill_keys(array_keys($offered), 'B');
        foreach ($bookings as $row) {
            $stage = 'C1';
            if ($row['persons'] >= 5) {
                $stage = 'C2';
            }
            if ($row['bookings'] >= 20) {
                $stage = 'D';
            }
            $stages[$row['cid']] = self::max($stages[$row['cid']] ?? null, $stage);
        }
        return $stages;
    }

    private function feedback(): array
    {
        $elements = $this->pairs(
            "SELECT `course_id`, COUNT(*) FROM `feedback` WHERE `course_id` IN (:ids) GROUP BY `course_id`"
        );
        $rows = $this->rows(
            "SELECT f.`course_id` AS cid, e.`user_id`, COUNT(DISTINCT e.`feedback_id`) AS n
             FROM `feedback_entries` AS e
             JOIN `feedback` AS f ON f.`id` = e.`feedback_id`
             " . self::isStudent('f.`course_id`', 'e.`user_id`') . "
             WHERE f.`course_id` IN (:ids)
             GROUP BY f.`course_id`, e.`user_id`"
        );
        $people = [];
        $deep = [];
        foreach ($rows as $row) {
            $people[$row['cid']] = ($people[$row['cid']] ?? 0) + 1;
            if ($row['n'] >= 0.5 * ($elements[$row['cid']] ?? 0)) {
                $deep[$row['cid']] = ($deep[$row['cid']] ?? 0) + 1;
            }
        }
        $stages = [];
        foreach ($elements as $id => $count) {
            $stage = 'B';
            if (!empty($people[$id])) {
                $stage = 'C1';
                if ($this->quotaAllowed($id) && $this->share($id, $people[$id]) >= 0.25) {
                    $stage = 'C2';
                    if ($count >= 3 && $this->share($id, $deep[$id] ?? 0) >= 0.25) {
                        $stage = 'D';
                    }
                }
            }
            $stages[$id] = $stage;
        }
        return $stages;
    }

    /**
     * Shared logic of LTI and ILIAS: use is only measurable through grades
     * (and, for LTI, consent to tools that belong to the course).
     *
     * @param array<string, int> $provided   course => number of provided objects
     * @param array $graded rows cid, item, user_id (student grades per graded item)
     * @param array<string, int> $graded_items course => number of graded items
     * @param array $consents rows cid, user_id
     * @param array<string, bool> $own_tools courses with a tool of their own
     */
    private function gradedStages(array $provided, array $graded, array $graded_items, array $consents, array $own_tools): array
    {
        $reached = [];
        $per_student = [];
        foreach ($graded as $row) {
            $reached[$row['cid']][$row['user_id']] = true;
            $per_student[$row['cid']][$row['user_id']][$row['item']] = true;
        }
        foreach ($consents as $row) {
            $reached[$row['cid']][$row['user_id']] = true;
        }

        $stages = [];
        foreach ($provided as $id => $count) {
            $measurable = !empty($graded_items[$id]) || isset($own_tools[$id]);
            if (!$measurable) {
                $stages[$id] = 'nm';
                continue;
            }
            $stage = 'B';
            $n = count($reached[$id] ?? []);
            if ($n > 0) {
                $stage = 'C1';
                if ($this->quotaAllowed($id) && $this->share($id, $n) >= 0.5) {
                    $stage = 'C2';
                    $items = (int) ($graded_items[$id] ?? 0);
                    if ($items >= 3) {
                        $deep = count(array_filter(
                            $per_student[$id] ?? [],
                            fn($set) => count($set) >= 0.5 * $items
                        ));
                        if ($this->share($id, $deep) >= 0.5) {
                            $stage = 'D';
                        }
                    }
                }
            }
            $stages[$id] = $stage;
        }
        return $stages;
    }

    private function lti(): array
    {
        $provided = $this->pairs(
            "SELECT `course_id`, COUNT(*) FROM `lti_resource_links` WHERE `course_id` IN (:ids) GROUP BY `course_id`"
        );
        $graded = $this->rows(
            "SELECT l.`course_id` AS cid, l.`id` AS item, g.`user_id`
             FROM `lti_grade` AS g
             JOIN `lti_resource_links` AS l ON l.`id` = g.`link_id`
             " . self::isStudent('l.`course_id`', 'g.`user_id`') . "
             WHERE l.`course_id` IN (:ids)"
        );
        $graded_items = $this->pairs(
            "SELECT l.`course_id`, COUNT(DISTINCT l.`id`)
             FROM `lti_grade` AS g JOIN `lti_resource_links` AS l ON l.`id` = g.`link_id`
             WHERE l.`course_id` IN (:ids) GROUP BY l.`course_id`"
        );
        $own_tools = $this->pairs(
            "SELECT `range_id`, 1 FROM `lti_tools` WHERE `range_id` IN (:ids) GROUP BY `range_id`"
        );
        $consents = $this->rows(
            "SELECT t.`range_id` AS cid, ps.`user_id`
             FROM `lti_tool_privacy_settings` AS ps
             JOIN `lti_tools` AS t ON t.`id` = ps.`tool_id`
             " . self::isStudent('t.`range_id`', 'ps.`user_id`') . "
             WHERE t.`range_id` IN (:ids) AND ps.`accepted` = 1"
        );
        return $this->gradedStages($provided, $graded, $graded_items, $consents, $own_tools);
    }

    private function ilias(): array
    {
        $provided = $this->pairs(
            "SELECT `object_id`, COUNT(*) FROM `object_contentmodules`
             WHERE `object_id` IN (:ids) AND `module_type` <> 'crs'
             GROUP BY `object_id`"
        );
        $graded = $this->rows(
            "SELECT d.`course_id` AS cid, d.`id` AS item, i.`user_id`
             FROM `grading_definitions` AS d
             JOIN `grading_instances` AS i ON i.`definition_id` = d.`id`
             " . self::isStudent('d.`course_id`', 'i.`user_id`') . "
             WHERE d.`tool` = 'ILIAS' AND d.`course_id` IN (:ids)"
        );
        $graded_items = $this->pairs(
            "SELECT `course_id`, COUNT(*) FROM `grading_definitions`
             WHERE `tool` = 'ILIAS' AND `course_id` IN (:ids) GROUP BY `course_id`"
        );
        return $this->gradedStages($provided, $graded, $graded_items, [], []);
    }

    private function schedule(): array
    {
        $session_types = self::getSessionTypes();

        $sessions = $this->pairs(
            "SELECT `range_id`, COUNT(*) FROM `termine`
             WHERE `range_id` IN (:ids) AND `date_typ` IN (:types) GROUP BY `range_id`",
            [':types' => $session_types]
        );
        $any_topic = $this->pairs(
            "SELECT t.`range_id`, 1 FROM `termine` AS t
             JOIN `themen_termine` AS tt ON tt.`termin_id` = t.`termin_id`
             WHERE t.`range_id` IN (:ids) GROUP BY t.`range_id`"
        );
        $covered = $this->rows(
            "SELECT t.`range_id` AS cid,
                    COUNT(DISTINCT t.`termin_id`) AS with_topic,
                    COUNT(DISTINCT CASE WHEN " . self::textLength('th.`description`') . " >= 200
                                        THEN t.`termin_id` END) AS with_description
             FROM `termine` AS t
             JOIN `themen_termine` AS tt ON tt.`termin_id` = t.`termin_id`
             JOIN `themen` AS th ON th.`issue_id` = tt.`issue_id`
             WHERE t.`range_id` IN (:ids) AND t.`date_typ` IN (:types)
             GROUP BY t.`range_id`",
            [':types' => $session_types]
        );
        $coverage = [];
        foreach ($covered as $row) {
            $coverage[$row['cid']] = $row;
        }

        $stages = ['_excluded' => []];
        foreach ($this->ids as $id) {
            $n = (int) ($sessions[$id] ?? 0);
            if ($n === 0) {
                $stages['_excluded'][$id] = true;
                continue;
            }
            if (!isset($any_topic[$id])) {
                continue;
            }
            $stage = 'O1';
            if (($coverage[$id]['with_topic'] ?? 0) >= 0.75 * $n) {
                $stage = 'O2';
                if (($coverage[$id]['with_description'] ?? 0) >= 0.75 * $n) {
                    $stage = 'O3';
                }
            }
            $stages[$id] = $stage;
        }
        return $stages;
    }

    private function scm(): array
    {
        $rows = $this->pairs(
            "SELECT `range_id`, 1 FROM `scm`
             WHERE `range_id` IN (:ids) AND " . self::textLength('`content`') . " >= 200
             GROUP BY `range_id`"
        );
        return array_map(fn() => 'O1', $rows);
    }

    private function gradebook(): array
    {
        $rows = $this->rows(
            "SELECT d.`course_id` AS cid, d.`id`, d.`weight`,
                    (SELECT COUNT(*) FROM `grading_instances` AS i
                     " . self::isStudent('d.`course_id`', 'i.`user_id`') . "
                     WHERE i.`definition_id` = d.`id`) AS rated
             FROM `grading_definitions` AS d
             WHERE d.`course_id` IN (:ids) AND d.`tool` NOT LIKE 'lti-%'"
        );
        $stages = [];
        $weighted = [];
        foreach ($rows as $row) {
            $stage = $row['rated'] > 0 ? 'O2' : 'O1';
            if ($row['rated'] > 0 && $row['weight'] > 0) {
                $weighted[$row['cid']] = ($weighted[$row['cid']] ?? 0) + 1;
            }
            $stages[$row['cid']] = self::max($stages[$row['cid']] ?? null, $stage);
        }
        foreach ($weighted as $id => $n) {
            if ($n >= 3) {
                $stages[$id] = 'O3';
            }
        }
        return $stages;
    }
}
