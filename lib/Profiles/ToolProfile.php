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

    /**
     * Profiles that exist, tool key => class.
     */
    public static function available(): array
    {
        return [
            'courseware' => CoursewareProfile::class,
            'vips'       => VipsProfile::class,
            'schedule'   => ScheduleProfile::class,
        ];
    }

    public static function for(string $key, DepthCalculator $calc): ?self
    {
        $class = self::available()[$key] ?? null;
        return $class ? new $class($calc) : null;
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
