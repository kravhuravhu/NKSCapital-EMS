<?php

namespace App\Console\Commands;

use App\Services\LeaveAccrualService;
use Illuminate\Console\Command;

class ReconcileLeaveBalances extends Command
{
    protected $signature = 'leave:reconcile {--fix : Set balance columns to match the last ledger row}';

    protected $description = 'Compare leave balances on users with the leave_balances ledger';

    public function handle(LeaveAccrualService $service): int
    {
        $result = $service->reconcile((bool) $this->option('fix'));

        if ($result['mismatches']) {
            $this->table(['User', 'Type', 'Balance now', 'Ledger says'], array_map(fn ($m) => [$m['user_id'], $m['type'], $m['column'], $m['ledger']], $result['mismatches']));
        }

        if ($result['chain_breaks']) {
            $this->warn(count($result['chain_breaks']) . ' ledger row(s) do not start where the previous one ended (review by hand).');
        }

        $this->info(sprintf('%d mismatch(es), %d fixed.', count($result['mismatches']), $result['fixed']));

        return $result['mismatches'] && ! $this->option('fix') ? self::FAILURE : self::SUCCESS;
    }
}
