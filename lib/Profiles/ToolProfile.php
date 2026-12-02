<?php

namespace ElanEv\UsageStats\Profiles;

use ElanEv\UsageStats\DepthCalculator;

/**
 * Content of a tool's Steckbrief: texts from docs/messkriterien.md plus the numbers.
 *
 * getData() returns:
 *   intro   string
 *   kpis    [{label, value, sub}]
 *   stairs  [{side, label, rule, note, count}]           cumulative course counts
 *   details [{title, rows: [{name, text}]}]               e.g. which blocks are activating
 *   panels  [{title, sub, how, basis, bars: [{label, count}]}]
 *   mix     {title, sub, parts: [{label, share}]} | null
 *   facts   [{title, items: [{label, value, def}]}]
 *   limits  [{head, text}]
 */
abstract class ToolProfile
{
    protected DepthCalculator $calc;

    public function __construct(DepthCalculator $calc)
    {
        $this->calc = $calc;
    }

    abstract public function getKey(): string;

    abstract public function getData(): array;

    /** False for profiles without stages; the page then shows no comparison. */
    public function hasStages(): bool
    {
        return true;
    }

    /**
     * Profiles that exist, tool key => class.
     */
    public static function available(): array
    {
        return [
            'courseware' => CoursewareProfile::class,
            'vips'       => VipsProfile::class,
            'schedule'   => ScheduleProfile::class,
            'forum'      => ForumProfile::class,
            'files'      => FilesProfile::class,
            'wiki'       => WikiProfile::class,
            'blubber'    => BlubberProfile::class,
            'consultation' => ConsultationProfile::class,
            'feedback'   => FeedbackProfile::class,
            'lti'        => LtiProfile::class,
            'ilias'      => IliasProfile::class,
            'scm'        => ScmProfile::class,
            'gradebook'  => GradebookProfile::class,
            'participants' => ParticipantsProfile::class,
        ];
    }

    public static function for(string $key, DepthCalculator $calc): ?self
    {
        $class = self::available()[$key] ?? null;
        return $class ? new $class($calc) : null;
    }

    // ------------------------------------------------------------------
    // Building blocks shared by the profiles
    // ------------------------------------------------------------------

    protected const STUDENT_STATUS = "('autor', 'user')";
    protected const TEACHER_STATUS = "('dozent', 'tutor')";

    /** Join condition: $user is a student of course $course. */
    protected static function studentJoin(string $course, string $user, string $alias = 'su'): string
    {
        return "JOIN `seminar_user` AS {$alias} ON {$alias}.`Seminar_id` = {$course}
                AND {$alias}.`user_id` = {$user} AND {$alias}.`status` IN " . self::STUDENT_STATUS;
    }

    protected static function teacherJoin(string $course, string $user, string $alias = 'tu'): string
    {
        return "JOIN `seminar_user` AS {$alias} ON {$alias}.`Seminar_id` = {$course}
                AND {$alias}.`user_id` = {$user} AND {$alias}.`status` IN " . self::TEACHER_STATUS;
    }

    /** Text length without HTML tags, as SQL expression. */
    protected static function textLength(string $column): string
    {
        return "CHAR_LENGTH(REGEXP_REPLACE(COALESCE({$column}, ''), '<[^>]*>', ''))";
    }

    /** Parameter for "IN (:ids)" that never is an empty list. */
    protected static function ids(array $ids): array
    {
        return [':ids' => $ids ?: ['']];
    }

    /**
     * Counts of a usage tool's stages.
     *
     * @return array{stages: array, all: int, activated: int, provided: string[], nm: int, reached: int, broad: int, intensive: int}
     */
    protected function stageSummary(): array
    {
        $stages = $this->calc->getStages($this->getKey());
        $order = ['none', 'A', 'B', 'C1', 'C2', 'D'];
        $provided = array_keys(array_filter($stages, fn($s) => !in_array($s, ['none', 'A'])));
        return [
            'stages'    => $stages,
            'all'       => count($stages),
            'activated' => count(array_filter($stages, fn($s) => $s !== 'none')),
            'provided'  => $provided,
            'nm'        => count(array_filter($stages, fn($s) => $s === 'nm')),
            'reached'   => self::atLeast($stages, $order, 'C1'),
            'broad'     => self::atLeast($stages, $order, 'C2'),
            'intensive' => self::atLeast($stages, $order, 'D'),
        ];
    }

    /**
     * Kennzahlen and Stufentreppe of a usage tool.
     *
     * @param array $rules keys A, B, Bplus (optional), C1, C2, D (optional) => rule text;
     *                     notes => [stage => note]; bplus_label, bplus_count for an extra offer stage
     */
    protected function usageHead(array $sum, array $rules): array
    {
        $all = $sum['all'];
        $provided = count($sum['provided']);
        $kpis = [
            ['label' => _('aktiviert'), 'value' => self::percent($sum['activated'], $all), 'sub' => self::number($sum['activated']) . ' LV'],
            ['label' => _('bereitgestellt'), 'value' => self::percent($provided, $all), 'sub' => self::number($provided) . ' LV'],
        ];
        $stairs = [
            ['side' => 'Angebot', 'label' => _('aktiviert'), 'count' => $sum['activated'], 'stage' => 'A', 'rule' => $rules['A']],
            ['side' => 'Angebot', 'label' => _('bereitgestellt'), 'count' => $provided, 'stage' => 'B', 'rule' => $rules['B']],
        ];
        if (isset($rules['Bplus'])) {
            $kpis[] = ['label' => $rules['bplus_label'], 'value' => self::percent($rules['bplus_count'], $all),
                       'sub' => sprintf(_('%s der bereitgestellten'), self::percent($rules['bplus_count'], $provided))];
            $stairs[] = ['side' => 'Angebot', 'label' => $rules['bplus_label'], 'count' => $rules['bplus_count'],
                         'stage' => 'Bplus', 'rule' => $rules['Bplus']];
        }
        $kpis[] = ['label' => _('erreicht'), 'value' => self::percent($sum['reached'], $all), 'sub' => self::number($sum['reached']) . ' LV'];
        $stairs[] = ['side' => 'Nutzung', 'label' => _('erreicht'), 'count' => $sum['reached'], 'stage' => 'C1', 'rule' => $rules['C1']];
        if (isset($rules['C2'])) {
            $stairs[] = ['side' => 'Nutzung', 'label' => _('in der Breite'), 'count' => $sum['broad'], 'stage' => 'C2', 'rule' => $rules['C2']];
        }
        if (isset($rules['D'])) {
            $kpis[] = ['label' => _('intensiv'), 'value' => self::percent($sum['intensive'], $all), 'sub' => self::number($sum['intensive']) . ' LV'];
            $stairs[] = ['side' => 'Nutzung', 'label' => _('intensiv'), 'count' => $sum['intensive'], 'stage' => 'D', 'rule' => $rules['D']];
        }
        foreach ($rules['notes'] ?? [] as $stage => $note) {
            foreach ($stairs as $i => $stair) {
                if ($stair['stage'] === $stage) {
                    $stairs[$i]['note'] = $note;
                }
            }
        }
        return ['total' => $all, 'kpis' => $kpis, 'stairs' => $stairs];
    }

    /**
     * Number of distinct weeks within the activity window, from a list of timestamps.
     *
     * @param int[] $timestamps
     */
    protected function weeks(array $timestamps): int
    {
        [$start, $end] = $this->calc->getActivityWindow();
        $weeks = [];
        foreach ($timestamps as $t) {
            if ($t >= $start && $t <= $end) {
                $weeks[intdiv($t - $start, 604800)] = true;
            }
        }
        return count($weeks);
    }

    protected static function generalLimits(): array
    {
        return [
            ['head' => _('Rollen nach heutigem Stand:'), 'text' => _('Wer inzwischen ausgetragen ist, zählt nicht mehr; Lehrende = dozent oder tutor, Studierende = autor oder user.')],
        ];
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    protected static function percent(float $part, float $total): string
    {
        if ($total <= 0) {
            return '–';
        }
        $value = $part / $total * 100;
        return ($value > 0 && $value < 1 ? number_format($value, 1, ',', '.') : number_format($value, 0, ',', '.')) . ' %';
    }

    protected static function number(float $value): string
    {
        return number_format($value, 0, ',', '.');
    }

    protected static function median(array $values): ?float
    {
        if (!$values) {
            return null;
        }
        sort($values);
        $n = count($values);
        $mid = intdiv($n, 2);
        return $n % 2 ? (float) $values[$mid] : ($values[$mid - 1] + $values[$mid]) / 2;
    }

    /**
     * Counts values into classes.
     *
     * @param float[] $values
     * @param array<string, array{0: float, 1: float}> $classes label => [min, max) (last max inclusive)
     * @return array<int, array{label: string, count: int}>
     */
    protected static function classes(array $values, array $classes): array
    {
        $bars = [];
        $labels = array_keys($classes);
        foreach ($classes as $label => [$min, $max]) {
            $last = $label === end($labels);
            $bars[] = [
                'label' => $label,
                'count' => count(array_filter(
                    $values,
                    fn($v) => $v >= $min && ($last ? $v <= $max : $v < $max)
                )),
            ];
        }
        return $bars;
    }

    protected static function quarterClasses(): array
    {
        return ['0–25 %' => [0, 0.25], '25–50 %' => [0.25, 0.5], '50–75 %' => [0.5, 0.75], '75–100 %' => [0.75, 1]];
    }

    /**
     * Cumulative count of courses reaching at least each stage.
     *
     * @param array<string, string> $stages
     * @param string[] $order stages from low to high
     */
    protected static function atLeast(array $stages, array $order, string $stage): int
    {
        $rank = array_flip($order);
        return count(array_filter($stages, fn($s) => isset($rank[$s]) && $rank[$s] >= $rank[$stage]));
    }
}
