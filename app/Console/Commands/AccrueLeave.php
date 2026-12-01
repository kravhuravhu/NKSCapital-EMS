<?php

namespace App\Console\Commands;

use App\Services\LeaveAccrualService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class AccrueLeave extends Command
{
    protected $signature = 'leave:accrue {--as-of= : Treat this date as today} {--from= : First run only: the date current balances are correct as of} {--dry-run : Show what would be credited}';

    protected $description = 'Credit leave balances from the accrual settings (safe to run daily; periods are never credited twice)';

    public function handle(LeaveAccrualService $service): int
    {
        $asOf = $this->option('as-of') ? Carbon::parse($this->option('as-of')) : now();
        $from = $this->option('from') ? Carbon::parse($this->option('from')) : null;

        try {
            $result = $service->run($asOf, $from, (bool) $this->option('dry-run'));
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            '%s%d period(s) for %d employee(s), %.2f days credited, %d capped at the entitlement.',
            $this->option('dry-run') ? '[dry run] ' : '',
            $result['periods'], $result['employees'], $result['credited'], $result['capped']
        ));

        return self::SUCCESS;
    }
}
