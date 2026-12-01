<?php

namespace App\Services;

use App\Models\PublicHoliday;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The one definition of a working day: not a weekend and not a public holiday.
 *
 * Statutory South African holidays are computed (including Easter and the rule that
 * a holiday falling on a Sunday moves to the Monday). The public_holidays table adds
 * one-off declarations and company closure days on top.
 */
class WorkingDayService
{
    private static array $memo = [];

    /** Call after the public_holidays table changes. */
    public static function flush(): void
    {
        self::$memo = [];
        Cache::put('holidays:version', (string) microtime(true), now()->addYear());
    }

    /** @return array<string, array{name: string, source: string}> keyed by Y-m-d */
    public function detailsForYear(int $year): array
    {
        $version = (string) Cache::get('holidays:version', 'v0');
        $key = "{$version}:{$year}";

        if (isset(self::$memo[$key])) {
            return self::$memo[$key];
        }

        $details = Cache::remember("holidays:{$key}", 3600, function () use ($year) {
            $list = [];

            foreach (self::statutoryForYear($year) as $date => $name) {
                $list[$date] = ['name' => $name, 'source' => 'statutory'];
            }

            try {
                $extras = PublicHoliday::where('is_active', true)
                    ->whereBetween('holiday_date', ["{$year}-01-01", "{$year}-12-31"])
                    ->get();

                foreach ($extras as $row) {
                    $list[$row->holiday_date->format('Y-m-d')] = ['name' => $row->name, 'source' => 'company'];
                }
            } catch (\Throwable $e) {
                // Table not migrated yet: statutory holidays still apply
                report($e);
            }

            ksort($list);

            return $list;
        });

        return self::$memo[$key] = $details;
    }

    /** @return array<string, string> date => name */
    public function holidaysForYear(int $year): array
    {
        return array_map(fn ($h) => $h['name'], $this->detailsForYear($year));
    }

    public function holidayName(Carbon|string $date): ?string
    {
        $date = Carbon::parse($date);

        return $this->holidaysForYear($date->year)[$date->format('Y-m-d')] ?? null;
    }

    public function isHoliday(Carbon|string $date): bool
    {
        return $this->holidayName($date) !== null;
    }

    public function isWorkingDay(Carbon|string $date): bool
    {
        $date = Carbon::parse($date);

        return ! $date->isWeekend() && ! $this->isHoliday($date);
    }

    /** Public holidays that fall on a weekday, between two dates inclusive. date => name */
    public function weekdayHolidaysBetween(Carbon $from, Carbon $to): array
    {
        $out = [];

        for ($year = $from->year; $year <= $to->year; $year++) {
            foreach ($this->holidaysForYear($year) as $date => $name) {
                $d = Carbon::parse($date);

                if ($d->gte($from->copy()->startOfDay()) && $d->lte($to->copy()->startOfDay()) && ! $d->isWeekend()) {
                    $out[$date] = $name;
                }
            }
        }

        ksort($out);

        return $out;
    }

    public function workingDaysBetween(Carbon $from, Carbon $to): int
    {
        $count = 0;

        for ($d = $from->copy()->startOfDay(); $d->lte($to->copy()->startOfDay()); $d->addDay()) {
            if ($this->isWorkingDay($d)) {
                $count++;
            }
        }

        return $count;
    }

    public function workingDaysInMonth(Carbon $month): int
    {
        return $this->workingDaysBetween($month->copy()->startOfMonth(), $month->copy()->endOfMonth());
    }

    /** The date n working days after $date (so n = 1 is the next working day). */
    public function addWorkingDays(Carbon $date, int $n): Carbon
    {
        $cursor = $date->copy();
        $added = 0;

        while ($added < $n) {
            $cursor->addDay();

            if ($this->isWorkingDay($cursor)) {
                $added++;
            }
        }

        return $cursor;
    }

    /** The date of the nth working day counting from $start (n = 1 is the first working day on or after it). */
    public function nthWorkingDayFrom(Carbon $start, int $n): Carbon
    {
        $cursor = $start->copy()->startOfDay();

        if ($n <= 0) {
            return $cursor;
        }

        $count = 0;

        while (true) {
            if ($this->isWorkingDay($cursor) && ++$count === $n) {
                return $cursor;
            }

            $cursor->addDay();
        }
    }

    // ------------------------------------------------------------------
    // Statutory holidays (Public Holidays Act). Pure: no database access.
    // ------------------------------------------------------------------

    /** @return array<string, string> date => name */
    public static function statutoryForYear(int $year): array
    {
        $fixed = [
            [1, 1, "New Year's Day"],
            [3, 21, 'Human Rights Day'],
            [4, 27, 'Freedom Day'],
            [5, 1, "Workers' Day"],
            [6, 16, 'Youth Day'],
            [8, 9, "National Women's Day"],
            [9, 24, 'Heritage Day'],
            [12, 16, 'Day of Reconciliation'],
            [12, 25, 'Christmas Day'],
            [12, 26, 'Day of Goodwill'],
        ];

        $easter = self::easterSunday($year);

        $holidays = [
            $easter->copy()->subDays(2)->format('Y-m-d') => 'Good Friday',
            $easter->copy()->addDay()->format('Y-m-d') => 'Family Day',
        ];

        $onSunday = [];

        foreach ($fixed as [$month, $day, $name]) {
            $date = Carbon::create($year, $month, $day)->startOfDay();
            $holidays[$date->format('Y-m-d')] = $name;

            if ($date->isSunday()) {
                $onSunday[] = [$date, $name];
            }
        }

        // A holiday that falls on a Sunday is observed on the next day that is not already a holiday
        foreach ($onSunday as [$date, $name]) {
            $observed = $date->copy()->addDay();

            while (isset($holidays[$observed->format('Y-m-d')])) {
                $observed->addDay();
            }

            $holidays[$observed->format('Y-m-d')] = $name . ' (observed)';
        }

        ksort($holidays);

        return $holidays;
    }

    /** Anonymous Gregorian algorithm, no calendar extension needed. */
    public static function easterSunday(int $year): Carbon
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return Carbon::create($year, $month, $day)->startOfDay();
    }
}