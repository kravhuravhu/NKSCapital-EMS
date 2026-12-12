<?php

namespace App\Console\Commands;

use App\Services\AuditService;
use Illuminate\Console\Command;

class RehashAuditChain extends Command
{
    protected $signature = 'audit:rehash {--force : Historical option, refused to preserve audit evidence}';
    protected $description = 'Check existing audit hashes without rewriting the audit chain';

    public function handle(): int
    {
        if ($this->option('force')) {
            $this->error('Audit hashes cannot be rewritten by this command.');
            return self::FAILURE;
        }

        $result = AuditService::verifyChain();
        $this->info("Checked {$result['checked_logs']} of {$result['total_logs']} audit entries.");

        if (! $result['is_valid']) {
            $this->error("Audit verification failed at log #{$result['broken_at']} ({$result['failure']}).");
            return self::FAILURE;
        }

        $this->info('Audit chain verified.');

        return self::SUCCESS;
    }
}
