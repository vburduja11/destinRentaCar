<?php

namespace App\Domain\Reports;

use App\Support\LocalTime;
use Illuminate\Support\Carbon;

/** A report window in local (Chicago) calendar days, held as UTC bounds [from, to). */
final class ReportPeriod
{
    public const PRESETS = ['month' => 'This month', 'quarter' => 'Last 3 months', 'year' => 'This year', 'custom' => 'Custom'];

    private function __construct(public readonly Carbon $localFrom, public readonly Carbon $localTo, public readonly string $label) {}

    public static function preset(string $range): self
    {
        $today = LocalTime::now()->startOfDay();

        return match ($range) {
            'quarter' => new self($today->copy()->startOfMonth()->subMonthsNoOverflow(2), $today->copy()->addDay(), 'Last 3 months'),
            'year' => new self($today->copy()->startOfYear(), $today->copy()->addDay(), 'This year'),
            default => new self($today->copy()->startOfMonth(), $today->copy()->addDay(), 'This month'),
        };
    }

    /** Both dates inclusive, Y-m-d in local time. Falls back to this month when they don't parse. */
    public static function custom(?string $from, ?string $to): self
    {
        try {
            $a = Carbon::createFromFormat('Y-m-d', (string) $from, LocalTime::zone())?->startOfDay();
            $b = Carbon::createFromFormat('Y-m-d', (string) $to, LocalTime::zone())?->startOfDay();
        } catch (\Throwable) {
            return self::preset('month');
        }
        if ($a === null || $b === null) {
            return self::preset('month');
        }
        if ($b->lt($a)) {
            [$a, $b] = [$b, $a];
        }

        return new self($a, $b->copy()->addDay(), $a->format('M j, Y').' – '.$b->format('M j, Y'));
    }

    public static function make(string $range, ?string $from = null, ?string $to = null): self
    {
        return $range === 'custom' ? self::custom($from, $to) : self::preset($range);
    }

    public function from(): Carbon
    {
        return $this->localFrom->copy()->utc();
    }

    public function to(): Carbon
    {
        return $this->localTo->copy()->utc();
    }

    public function days(): int
    {
        return max(1, (int) round($this->localFrom->diffInDays($this->localTo)));
    }
}
