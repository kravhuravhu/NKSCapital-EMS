<?php

namespace App\Services;

use App\Models\Client;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class TimesheetPublication
{
    public const TABLE = 'client_timesheet_publications';

    public static function revisions(array $ids): array
    {
        if (!$ids || !Schema::hasTable(self::TABLE)) {
            return [];
        }

        return DB::table(self::TABLE)->whereIn('client_id', $ids)
            ->where('schema_version', ClientTimesheetLayout::VERSION)->pluck('revision', 'client_id')->all();
    }

    public static function draft(int $id, int $revision): object
    {
        $client = Client::where('is_active', true)->where('status', 'active')->findOrFail($id);
        $row = DB::table('client_timesheet_drafts')->where('client_id', $id)->first();
        abort_unless($row && (int) $row->revision === $revision
            && (int) $row->schema_version === ClientTimesheetLayout::VERSION, 409, 'Reload the latest saved draft.');

        return (object) ['company' => $client->company_name, 'settings' => $row->settings];
    }

    public const HISTORY = 'timesheet_layout_history';

    public static function history(int $id): array
    {
        if (!Schema::hasTable(self::HISTORY)) {
            return [];
        }

        return DB::table(self::HISTORY)->where('client_id', $id)->latest('id')
            ->get(['id','revision','actor_id','restored_from','created_at'])->all();
    }

    public static function archived(int $id, int $event): object
    {
        $client = Client::where('is_active', true)->where('status', 'active')->findOrFail($id);
        $row = DB::table(self::HISTORY)->where('client_id', $id)->where('id', $event)->first();
        abort_unless($row, 404);
        abort_unless((int) $row->schema_version === ClientTimesheetLayout::VERSION
            && hash_equals($row->sha256, hash('sha256', $row->settings)), 409, 'Invalid layout snapshot.');
        $row->company = $client->company_name;

        return $row;
    }

    public static function publish(int $id, int $revision, int $actor, int $expected = 0, ?int $restore = null): void
    {
        abort_unless(Schema::hasTable(self::TABLE) && Schema::hasTable(self::HISTORY), 503, 'Run migrations 028 and 029.');
        DB::transaction(function () use ($id, $revision, $actor, $expected, $restore) {
            Client::lockForUpdate()->findOrFail($id);
            $draft = self::draft($id, $revision);
            $table = DB::table(self::TABLE)->where('client_id', $id);
            $active = $table->lockForUpdate()->first();
            $last = DB::table(self::HISTORY)->where('client_id', $id)->latest('id')->first();
            abort_unless((int) ($last->id ?? 0) === $expected
                && (int) ($active->revision ?? 0) === (int) ($last->revision ?? 0), 409, 'Reload publication history.');
            $source = $restore === null ? $draft : self::archived($id, $restore);
            $target = (int) ($source->revision ?? $revision);
            if ((int) ($active->revision ?? 0) === $target) {
                return;
            }
            ClientTimesheetPdf::sample($source, $target);
            $values = ['settings' => $source->settings, 'revision' => $target,
                'schema_version' => ClientTimesheetLayout::VERSION, 'updated_by' => $actor, 'updated_at' => now()];
            if ($active) {
                $table->update($values);
            } else {
                $table->insert($values + ['client_id' => $id, 'created_at' => now()]);
            }
            $hash = hash('sha256', $source->settings);
            $event = DB::table(self::HISTORY)->insertGetId([
                'client_id'=>$id, 'revision'=>$target, 'schema_version'=>ClientTimesheetLayout::VERSION,
                'settings'=>$source->settings, 'sha256'=>$hash, 'actor_id'=>$actor,
                'restored_from'=>$restore, 'created_at'=>now(),
            ]);
            AuditService::log($restore ? 'TIMESHEET_LAYOUT_RESTORED' : 'TIMESHEET_LAYOUT_PUBLISHED',
                self::TABLE, $id, ['revision'=>$active?->revision],
                ['revision'=>$target, 'event'=>$event, 'restored_from'=>$restore, 'sha256'=>$hash], $actor);
        });
    }

    // A single internal approval must never carry one customer's branding over another's rows.
    public static function render(array $selection, $sheet, $user, $details): ?string
    {
        if ($selection['error'] || count($selection['groups']) !== 1) {
            return null;
        }
        $group = reset($selection['groups']);
        $revision = $group['published_revision'] ?? null;
        if (!$revision) {
            return null;
        }
        $row = DB::table(self::TABLE)->where('client_id', $group['client_id'])
            ->where('revision', $revision)->where('schema_version', ClientTimesheetLayout::VERSION)->first();
        abort_unless($row, 409, 'The published layout changed. Try again.');
        $fields = ['client' => $group['name'], 'employee' => $user->full_name,
            'employee_no' => $user->employee_number, 'project' => implode(', ', $group['projects']),
            'period' => $sheet->month_year->format('F Y')];

        return (new ClientTimesheetPdf)->generate($row->settings, $fields, $details, $sheet->notes,
            $sheet instanceof \App\Models\PRTimesheet ? $sheet : null);
    }
}
