<?php

namespace App\Services;

use App\Models\LeaveBalance;
use App\Models\LeaveConfig;
use App\Models\SystemConfig;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Credits leave balances from the accrual settings in leave_configs.
 *
 * Every credit is a leave_balances ledger row carrying an accrual_period key, and the
 * database has a unique index on (user, type, period). Running it twice, or catching up
 * after a missed night, can therefore never credit a period twice.
 */
class LeaveAccrualService
{
    public const ANCHOR_KEY = 'leave.accrual_start';

    public const TYPES = ['annual', 'sick', 'family', 'unpaid', 'study', 'maternity', 'paternity'];

    public function storedAnchor(): ?Carbon
    {
        $value = SystemConfig::get(self::ANCHOR_KEY);

        return $value ? Carbon::parse($value)->startOfDay() : null;
    }

    private function storeAnchor(Carbon $date): void
    {
        SystemConfig::updateOrCreate(
            ['config_key' => self::ANCHOR_KEY],
            [
                'config_value' => $date->format('Y-m-d'),
                'config_type' => 'string',
                'description' => 'Date from which leave accrual is applied. Balances before this date are taken as correct.',
            ]
        );
    }

    /** @return \Illuminate\Support\Collection<int, LeaveConfig> */
    private function accruableConfigs()
    {
        return LeaveConfig::where('is_accruable', true)
            ->where('is_infinite_balance', false)
            ->where('accrual_rate', '>', 0)
            ->whereNotIn('accrual_frequency', ['none'])
            ->get()
            ->filter(fn ($c) => in_array($c->leave_type, self::TYPES, true));
    }

    /**
     * @return array{credited: float, periods: int, capped: int, employees: int, rows: array}
     */
    public function run(Carbon $asOf, ?Carbon $from = null, bool $dryRun = false): array
    {
        $asOf = $asOf->copy()->startOfDay();
        $anchor = $this->storedAnchor() ?? $from?->copy()->startOfDay();

        if (! $anchor) {
            throw new \RuntimeException(
                'No accrual start date is set. Run once with --from=YYYY-MM-DD, the date your current balances are correct as of.'
            );
        }

        if (! $dryRun && ! $this->storedAnchor()) {
            $this->storeAnchor($anchor);
        }

        $summary = ['credited' => 0.0, 'periods' => 0, 'capped' => 0, 'employees' => 0, 'rows' => []];
        $configs = $this->accruableConfigs();

        if ($configs->isEmpty()) {
            return $summary;
        }

        // Active staff, plus anyone who left since the start date so their final part-month is still credited
        User::where(fn ($q) => $q->where('is_active', true)->orWhere('termination_date', '>=', $anchor->toDateString()))
            ->whereIn('employee_type', ['ps', 'pr'])
            ->whereNotNull('hire_date')
            ->orderBy('id')
            ->chunkById(200, function ($users) use ($configs, $asOf, $anchor, $dryRun, &$summary) {
                foreach ($users as $user) {
                    $touched = false;

                    foreach ($configs as $config) {
                        $touched = $this->accrueUser($user, $config, $asOf, $anchor, $dryRun, $summary) || $touched;
                    }

                    $summary['employees'] += $touched ? 1 : 0;
                }
            });

        return $summary;
    }

    private function accrueUser(User $user, LeaveConfig $config, Carbon $asOf, Carbon $anchor, bool $dryRun, array &$summary): bool
    {
        $type = $config->leave_type;
        $begin = $user->hire_date->copy()->startOfDay()->max($anchor);
        $done = LeaveBalance::where('user_id', $user->id)
            ->where('leave_type', $type)
            ->whereNotNull('accrual_period')
            ->pluck('accrual_period')
            ->flip();

        $cap = (float) $config->default_entitlement > 0
            ? (float) $config->default_entitlement + ($config->is_carryover_allowed ? (float) $config->max_carryover : 0.0)
            : null;

        $balance = (float) $user->getLeaveBalance($type);
        $touched = false;

        foreach ($this->periods($config->accrual_frequency, $begin, $asOf) as [$key, $start, $end]) {
            if ($done->has($key)) {
                continue;
            }

            $fraction = $this->employedFraction($user, $start, $end);

            if ($fraction <= 0) {
                continue;
            }

            $credit = round((float) $config->accrual_rate * $fraction, 2);
            $capped = false;

            if ($cap !== null && $balance + $credit > $cap) {
                $credit = round(max(0.0, $cap - $balance), 2);
                $capped = true;
            }

            $summary['periods']++;
            $summary['capped'] += $capped ? 1 : 0;
            $summary['credited'] = round($summary['credited'] + $credit, 2);
            $summary['rows'][] = ['user_id' => $user->id, 'type' => $type, 'period' => $key, 'credit' => $credit, 'capped' => $capped];
            $touched = true;

            if ($dryRun) {
                $balance += $credit;
                continue;
            }

            $written = $this->writeLedger(
                $user->id,
                $type,
                $credit,
                'accrual',
                $key,
                sprintf('Accrual %s (%s)%s', $type, $key, $capped ? ' capped at ' . $cap : '')
            );

            if ($written !== null) {
                $balance = $written;
            }
        }

        return $touched;
    }

    /**
     * Opening balances for a new employee. Types that accrue start at zero and build up;
     * types with a fixed entitlement get it up front. Idempotent per type.
     */
    public function initialBalances(User $user): array
    {
        $given = [];

        foreach (\App\Models\LeaveConfig::all() as $config) {
            if (! in_array($config->leave_type, self::TYPES, true) || $config->is_infinite_balance) {
                continue;
            }

            $accrues = $config->is_accruable && (float) $config->accrual_rate > 0 && $config->accrual_frequency !== 'none';
            $amount = (float) $config->default_entitlement;

            if ($accrues || $amount <= 0 || (float) $user->getLeaveBalance($config->leave_type) > 0) {
                continue;
            }

            $this->writeLedger($user->id, $config->leave_type, $amount, 'manual_adjustment', 'INIT-' . $config->leave_type, 'Initial entitlement on joining');
            $given[$config->leave_type] = $amount;
        }

        return $given;
    }

    /**
     * After a rehire: mark the periods the person was away as processed, so accrual does not
     * back-pay time they were not employed. Periods that began on or before the last day are left
     * alone (that part-month is paid by the normal run).
     */
    public function markGapPeriods(User $user, Carbon $lastDay, Carbon $returnedOn): int
    {
        $written = 0;

        foreach ($this->accruableConfigs() as $config) {
            $done = LeaveBalance::where('user_id', $user->id)->where('leave_type', $config->leave_type)->whereNotNull('accrual_period')->pluck('accrual_period')->flip();

            foreach ($this->periods($config->accrual_frequency, $lastDay->copy()->startOfDay(), $returnedOn->copy()->startOfDay()) as [$key, $start]) {
                if ($start->lte($lastDay) || $done->has($key)) {
                    continue;
                }

                if ($this->writeLedger($user->id, $config->leave_type, 0.0, 'accrual', $key, "Not employed ({$key})") !== null) {
                    $written++;
                }
            }
        }

        return $written;
    }

    /** Fraction of the period the employee was employed (hire and termination pro-rate). */
    private function employedFraction(User $user, Carbon $start, Carbon $end): float
    {
        $from = $user->hire_date->copy()->startOfDay()->max($start);
        $to = $user->termination_date ? $user->termination_date->copy()->startOfDay()->min($end) : $end->copy();

        if ($from->gt($to)) {
            return 0.0;
        }

        $employed = (int) $from->diffInDays($to) + 1;
        $total = (int) $start->diffInDays($end) + 1;

        return min(1.0, $employed / $total);
    }

    /** Completed periods (ended before $asOf) from $begin. Yields [key, start, end]. */
    private function periods(string $frequency, Carbon $begin, Carbon $asOf): \Generator
    {
        $guard = 0;

        switch ($frequency) {
            case 'yearly':
                for ($p = $begin->copy()->startOfYear(); $p->copy()->endOfYear()->startOfDay()->lt($asOf) && $guard++ < 100; $p->addYear()) {
                    yield [$p->format('Y'), $p->copy(), $p->copy()->endOfYear()->startOfDay()];
                }
                break;

            case 'weekly':
                for ($p = $begin->copy()->startOfWeek(Carbon::MONDAY); $p->copy()->endOfWeek(Carbon::SUNDAY)->startOfDay()->lt($asOf) && $guard++ < 1500; $p->addWeek()) {
                    yield [$p->format('o-\WW'), $p->copy(), $p->copy()->endOfWeek(Carbon::SUNDAY)->startOfDay()];
                }
                break;

            case 'daily':
                for ($p = $begin->copy(); $p->lt($asOf) && $guard++ < 4000; $p->addDay()) {
                    yield [$p->format('Y-m-d'), $p->copy(), $p->copy()];
                }
                break;

            case 'monthly':
            default:
                for ($p = $begin->copy()->startOfMonth(); $p->copy()->endOfMonth()->startOfDay()->lt($asOf) && $guard++ < 600; $p->addMonthNoOverflow()) {
                    yield [$p->format('Y-m'), $p->copy(), $p->copy()->endOfMonth()->startOfDay()];
                }
        }
    }

    /**
     * Change one balance and record it. Returns the new balance, or null when the
     * period was already recorded (a concurrent run got there first).
     */
    private function writeLedger(int $userId, string $type, float $delta, string $referenceType, string $period, string $reason): ?float
    {
        try {
            return DB::transaction(function () use ($userId, $type, $delta, $referenceType, $period, $reason) {
                $user = User::lockForUpdate()->findOrFail($userId);
                $before = (float) $user->getLeaveBalance($type);

                LeaveBalance::forceCreate([
                    'user_id' => $userId,
                    'leave_type' => $type,
                    'balance_before' => $before,
                    'balance_after' => round($before + $delta, 2),
                    'adjustment_reason' => $reason,
                    'reference_type' => $referenceType,
                    'accrual_period' => $period,
                    'adjusted_at' => now(),
                ]);

                if ($delta != 0.0) {
                    $user->addLeaveBalance($type, $delta);
                }

                return round($before + $delta, 2);
            });
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'lb_period_unique') || str_contains(strtolower($e->getMessage()), 'unique')) {
                return null;
            }

            throw $e;
        }
    }

    /**
     * Year-end: forfeit what the carry-over rules do not allow. Dry run unless $apply.
     * Not allowed to carry over: the whole balance goes. Allowed with a limit: the excess goes.
     * Allowed with no limit (max_carryover = 0): untouched.
     *
     * @return array{rows: array, forfeited: float}
     */
    public function yearEnd(int $year, bool $apply = false): array
    {
        $result = ['rows' => [], 'forfeited' => 0.0];
        $period = "YE-{$year}";

        foreach ($this->accruableConfigs() as $config) {
            $type = $config->leave_type;
            $keep = $config->is_carryover_allowed ? (float) $config->max_carryover : 0.0;

            if ($config->is_carryover_allowed && $limit <= 0) {
                continue;
            }

            $keep = $config->is_carryover_allowed ? $limit : 0.0;

            User::where('is_active', true)->whereIn('employee_type', ['ps', 'pr'])->orderBy('id')
                ->chunkById(200, function ($users) use ($type, $keep, $period, $apply, &$result) {
                    foreach ($users as $user) {
                        $balance = (float) $user->getLeaveBalance($type);
                        $excess = round($balance - $keep, 2);

                        if ($excess <= 0) {
                            continue;
                        }

                        $already = LeaveBalance::where('user_id', $user->id)->where('leave_type', $type)->where('accrual_period', $period)->exists();

                        if ($already) {
                            continue;
                        }

                        $result['rows'][] = ['user_id' => $user->id, 'type' => $type, 'balance' => $balance, 'forfeit' => $excess];
                        $result['forfeited'] = round($result['forfeited'] + $excess, 2);

                        if ($apply) {
                            $this->writeLedger($user->id, $type, -$excess, 'year_end_forfeit', $period, "Year-end {$period}: forfeited {$excess} above carry-over limit {$keep}");
                        }
                    }
                });
        }

        return $result;
    }

    /**
     * Compare each user's balance column with the last ledger row.
     *
     * @return array{mismatches: array, chain_breaks: array, fixed: int}
     */
    public function reconcile(bool $alignColumnsToLedger = false): array
    {
        $out = ['mismatches' => [], 'chain_breaks' => [], 'fixed' => 0];

        User::whereIn('employee_type', ['ps', 'pr'])->orderBy('id')->chunkById(200, function ($users) use ($alignColumnsToLedger, &$out) {
            foreach ($users as $user) {
                foreach (self::TYPES as $type) {
                    $rows = LeaveBalance::where('user_id', $user->id)->where('leave_type', $type)->orderBy('id')->get();

                    if ($rows->isEmpty()) {
                        continue;
                    }

                    $previous = null;

                    foreach ($rows as $row) {
                        if ($previous !== null && abs((float) $row->balance_before - (float) $previous->balance_after) > 0.005) {
                            $out['chain_breaks'][] = [
                                'user_id' => $user->id, 'type' => $type, 'ledger_id' => $row->id,
                                'expected_before' => (float) $previous->balance_after, 'actual_before' => (float) $row->balance_before,
                            ];
                        }

                        $previous = $row;
                    }

                    $ledger = (float) $previous->balance_after;
                    $column = (float) $user->getLeaveBalance($type);

                    if (abs($ledger - $column) > 0.005) {
                        $out['mismatches'][] = ['user_id' => $user->id, 'type' => $type, 'column' => $column, 'ledger' => $ledger];

                        if ($alignColumnsToLedger) {
                            $user->{'leave_balance_' . $type} = $ledger;
                            $user->save();
                            $out['fixed']++;
                        }
                    }
                }
            }
        });

        return $out;
    }
}