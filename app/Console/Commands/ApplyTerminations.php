<?php

namespace App\Console\Commands;

use App\Services\EmployeeLifecycleService;
use Illuminate\Console\Command;

class ApplyTerminations extends Command
{
    protected $signature = 'employees:apply-terminations';

    protected $description = 'Switch off accounts whose last working day has passed (sessions, tokens, contracts, assignments)';

    public function handle(EmployeeLifecycleService $service): int
    {
        $this->info($service->applyDueTerminations() . ' account(s) deactivated.');

        return self::SUCCESS;
    }
}
