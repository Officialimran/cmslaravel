<?php

namespace App\Services\Reports;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;

/**
 * The date range of a report or dashboard and how its figures are grouped over time.
 */
final class ReportPeriod
{
    /**
     * @var list<string>
     */
    public const GROUPS = ['day', 'week', 'month', 'year'];

    public readonly CarbonImmutable $from;

    public readonly CarbonImmutable $to;

    public readonly string $group;

    public function __construct(CarbonInterface $from, CarbonInterface $to, ?string $group = null)
    {
        $this->from = CarbonImmutable::instance($from)->startOfDay();
        $this->to = CarbonImmutable::instance($to)->endOfDay();
        $this->group = in_array($group, self::GROUPS, true) ? $group : $this->automaticGroup();
    }

    /**
     * Longest period a report covers, in days (about five years).
     */
    public const MAX_DAYS = 1830;

    /**
     * From request filters (dates as Y-m-d). Missing or unreadable dates fall back to the last 30
     * days, swapped dates are put in order and periods longer than MAX_DAYS are shortened.
     *
     * @param  array<string, mixed>  $filters
     */
    public static function fromFilters(array $filters): self
    {
        $date = function (mixed $value): ?CarbonImmutable {
            if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
                return null;
            }

            $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $value);

            return $parsed !== null && $parsed->format('Y-m-d') === $value ? $parsed : null;
        };

        $to = $date($filters['to'] ?? null) ?? CarbonImmutable::today();
        $from = $date($filters['from'] ?? null) ?? $to->subDays(29);

        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        if ($from->diffInDays($to) > self::MAX_DAYS) {
            $from = $to->subDays(self::MAX_DAYS);
        }

        $group = $filters['group'] ?? null;

        return new self($from, $to, is_string($group) ? $group : null);
    }

    /**
     * The same length of time just before this period (for "compared with" figures).
     */
    public function previous(): self
    {
        $days = (int) $this->from->diffInDays($this->to->startOfDay()) + 1;

        return new self($this->from->subDays($days), $this->from->subDay(), $this->group);
    }

    /**
     * Key of the group a moment falls in: 2026-12-13, 2026-W50, 2026-12 or 2026.
     */
    public function bucket(CarbonInterface $moment): string
    {
        return match ($this->group) {
            'day' => $moment->format('Y-m-d'),
            'week' => $moment->format('o-\\WW'),
            'month' => $moment->format('Y-m'),
            default => $moment->format('Y'),
        };
    }

    /**
     * Every group in the period in order, with its label (empty groups included).
     *
     * @return array<string, string>
     */
    public function buckets(): array
    {
        $interval = match ($this->group) {
            'day' => '1 day',
            'week' => '1 week',
            'month' => '1 month',
            default => '1 year',
        };
        $start = match ($this->group) {
            'day' => $this->from,
            'week' => $this->from->startOfWeek(CarbonInterface::MONDAY),
            'month' => $this->from->startOfMonth(),
            default => $this->from->startOfYear(),
        };
        $buckets = [];

        foreach (CarbonPeriod::create($start, $interval, $this->to) as $moment) {
            $buckets[$this->bucket($moment)] = $this->label($moment);
        }

        return $buckets;
    }

    /**
     * @return array{from: string, to: string, group: string}
     */
    public function toArray(): array
    {
        return ['from' => $this->from->toDateString(), 'to' => $this->to->toDateString(), 'group' => $this->group];
    }

    /**
     * "1 Dec 2026 – 31 Dec 2026".
     */
    public function description(): string
    {
        return $this->from->format('j M Y').' – '.$this->to->format('j M Y');
    }

    private function label(CarbonInterface $moment): string
    {
        return match ($this->group) {
            'day' => $moment->format('j M Y'),
            'week' => 'Week of '.$moment->copy()->startOfWeek(CarbonInterface::MONDAY)->format('j M Y'),
            'month' => $moment->format('M Y'),
            default => $moment->format('Y'),
        };
    }

    private function automaticGroup(): string
    {
        $days = (int) $this->from->diffInDays($this->to);

        return match (true) {
            $days <= 45 => 'day',
            $days <= 190 => 'week',
            $days <= 1100 => 'month',
            default => 'year',
        };
    }
}
