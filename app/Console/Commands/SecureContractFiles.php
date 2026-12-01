<?php

namespace App\Console\Commands;

use App\Models\Contract;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class SecureContractFiles extends Command
{
    protected $signature = 'contracts:secure-files {--dry-run : List what would move}';

    protected $description = 'Move contract PDFs from the public disk (reachable by URL) to the private disk. Safe to run twice.';

    public function handle(): int
    {
        $moved = 0;
        $missing = 0;

        foreach (Contract::query()->get(['id', 'file_path', 'signed_file_path']) as $contract) {
            foreach ([$contract->file_path, $contract->signed_file_path] as $path) {
                if (! $path) {
                    continue;
                }

                if (Storage::disk('local')->exists($path)) {
                    continue; // already private
                }

                if (! Storage::disk('public')->exists($path)) {
                    $missing++;
                    $this->warn("Contract {$contract->id}: file not found at {$path}");
                    continue;
                }

                if (! $this->option('dry-run')) {
                    Storage::disk('local')->put($path, Storage::disk('public')->get($path));
                    Storage::disk('public')->delete($path);
                }

                $moved++;
            }
        }

        $this->info(($this->option('dry-run') ? '[dry run] ' : '') . "{$moved} file(s) moved to private storage, {$missing} missing.");

        return self::SUCCESS;
    }
}
