<?php

namespace App\Console\Commands;

use App\Services\LeaveAccrualService;
use Illuminate\Console\Command;

class LeaveYearEnd extends Command
{
    protected $signature = 'leave:year-end {year : The year that just ended} {--apply : Write the forfeits (default is a dry run)}';

    protected $description = 'Apply carry-over limits at year end. Dry run by default; review the list before using --apply.';

    public function handle(LeaveAccrualService $service): int
    {
        $apply = (bool) $this->option('apply');
        $result = $service->yearEnd((int) $this->argument('year'), $apply);

        if ($result['rows']) {
            $this->table(['User', 'Type', 'Balance', 'Forfeit'], array_map(fn ($r) => [$r['user_id'], $r['type'], $r['balance'], $r['forfeit']], $result['rows']));
        }

        $this->info(sprintf('%s%d balance(s), %.2f days %s.', $apply ? '' : '[dry run] ', count($result['rows']), $result['forfeited'], $apply ? 'forfeited' : 'would be forfeited'));

        return self::SUCCESS;
    }
}
