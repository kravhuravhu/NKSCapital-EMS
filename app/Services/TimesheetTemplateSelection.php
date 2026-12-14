<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Project;
use App\Models\PSTimesheet;
use App\Models\User;

final class TimesheetTemplateSelection
{
    // Only resolve projects returned by the server for the editor. Stored rows
    // have already passed TimesheetRulesService at creation or update.
    public static function resolve(User $user, iterable $entries, ?array $allowedIds): array
    {
        $ids = [];
        $manual = false;
        $unknown = false;
        $leave = false;
        foreach ($entries as $row) {
            if (($row['entry_type'] ?? 'work') !== 'work') {
                $leave = true;
                continue;
            }
            if ($allowedIds !== null && max((float) ($row['hours_worked'] ?? 0), (float) ($row['overtime_hours'] ?? 0),
                (float) ($row['weekend_holiday_hours'] ?? 0)) <= 0) {
                continue;
            }
            $id = $row['project_id'] ?? null;
            if ($id === 'other' || ($id === null && $allowedIds === null)) {
                $manual = true;
            } elseif (!is_scalar($id) || !ctype_digit((string) $id) || (int) $id < 1
                || ($allowedIds !== null && !in_array((int) $id, $allowedIds, true))) {
                $unknown = true;
            } else {
                $ids[(int) $id] = (int) $id;
            }
        }

        $projects = Project::whereKey(array_values($ids))->get(['id','client_id','project_type','name']);
        $unknown = $unknown || count($ids) !== $projects->count();
        $groups = [];
        foreach ($projects as $project) {
            $key = $project->project_type === 'internal' ? 0 : (int) $project->client_id;
            if (!$key && $project->project_type !== 'internal') {
                $unknown = true;
                continue;
            }
            $groups[$key][] = $project->name;
        }

        $ps = $user->employee_type === 'ps';
        $profile = (int) $user->client_id;
        if ($manual || ($leave && !$ids && !$unknown)) {
            $groups[$ps ? $profile : 0][] = $manual ? 'Other' : 'Leave';
        }
        $clients = Client::with('template')->whereKey(array_filter(array_keys($groups)))->get()->keyBy('id');
        $published = TimesheetPublication::revisions($clients->keys()->all());
        $selections = [];
        $error = null;
        foreach ($groups as $id => $names) {
            $client = $clients->get($id);
            $active = $client && $client->is_active && $client->status === 'active';
            $template = $active ? $client->template : null;
            $uploaded = $template?->exists && $template->is_active && (int) $template->client_id === $id;
            if ($id && !$active) {
                $error = 'A project client is missing or inactive. Contact your administrator.';
            }
            $revision = $active ? ($published[$id] ?? null) : null;
            $selections[$id] = [
                'client_id' => $id ?: null,
                'name' => $id ? ($client?->company_name ?? 'Unavailable client') : 'NKS internal',
                'projects' => $names,
                'published_revision' => $revision,
                'template_id' => !$revision && $uploaded ? $template->id : null,
                'label' => $revision ? "Published layout · revision $revision"
                    : ($id && !$active ? 'Unavailable' : ($uploaded ? 'Client upload on file' : 'Standard layout')),
            ];
        }
        if ($unknown) {
            $error = 'Select an available project or Other for each work entry.';
        } elseif ($ps && (!$profile || count($groups) !== 1 || !isset($groups[$profile]))) {
            $error = 'A client PDF requires work for one client matching your PS assignment. Check your projects with your administrator.';
        }
        return ['groups' => $selections, 'error' => $error];
    }

    public static function external(User $user, PSTimesheet $sheet, bool $generated = false): array
    {
        $selection = self::resolve($user, $sheet->details, null);
        if ($user->employee_type !== 'ps' || (int) $sheet->user_id !== (int) $user->id) {
            $selection['error'] = 'This timesheet requires its assigned PS employee.';
        }
        if ($generated && !$selection['error']) {
            $audit = AuditLog::where('action', 'PS_TEMPLATE_GENERATED')
                ->where('table_name', 'ps_timesheets')->where('record_id', $sheet->id)->latest('id')->first();
            $original = $audit?->new_values['selection']['client_id'] ?? null;
            // Earlier generation events did not record a client.
            if ($original !== null && (int) $original !== (int) $user->client_id) {
                $selection['error'] = 'The client changed after generation. Contact your administrator before continuing.';
            }
        }
        return $selection;
    }
}
