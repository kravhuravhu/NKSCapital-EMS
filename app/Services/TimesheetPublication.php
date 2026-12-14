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

    public static function publish(int $id, int $revision, int $actor): void
    {
        abort_unless(Schema::hasTable(self::TABLE), 503, 'Run migration 028 before publishing.');
        DB::transaction(function () use ($id, $revision, $actor) {
            Client::lockForUpdate()->findOrFail($id);
            $draft = self::draft($id, $revision);
            ClientTimesheetPdf::sample($draft, $revision);
            $table = DB::table(self::TABLE)->where('client_id', $id);
            $values = ['settings' => $draft->settings, 'revision' => $revision,
                'schema_version' => ClientTimesheetLayout::VERSION, 'updated_by' => $actor, 'updated_at' => now()];
            if ($table->exists()) {
                $table->update($values);
            } else {
                $table->insert($values + ['client_id' => $id, 'created_at' => now()]);
            }
            AuditService::log('TIMESHEET_LAYOUT_PUBLISHED', self::TABLE, $id, null,
                ['revision' => $revision, 'sha256' => hash('sha256', $draft->settings)], $actor);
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
