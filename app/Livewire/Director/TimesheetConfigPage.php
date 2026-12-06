<?php

namespace App\Livewire\Director;

use App\Livewire\Concerns\HasFlashMessages;
use App\Support\Api;
use Livewire\Component;

class TimesheetConfigPage extends Component
{
    use HasFlashMessages;

    public bool $loading = true;
    public bool $saving = false;
    public ?string $error = null;
    public ?string $flash = null;

    public array $configs = [];
    public array $clients = [];
    public array $employees = [];
    public bool $employeesLoading = false;
    public string $employeeSearch = '';

    public bool $showCreate = false;
    public bool $showEdit = false;
    public array $form = [];
    public string $savePassword = '';

    public bool $showAssign = false;
    public ?int $assignUserId = null;
    public string $assignUserName = '';
    public string $assignConfigId = '';

    public function initPage(): void
    {
        $this->load();
        $this->loadClients();
        $this->loadEmployees();
    }

    public function load(): void
    {
        $this->loading = true;
        $this->error = null;

        $res = Api::get('/admin/timesheet-config');
        if (! $res['ok']) {
            $this->error = $res['message'] ?? 'Unable to load timesheet policies.';
            $this->loading = false;
            return;
        }

        $this->configs = collect($res['data'] ?? [])
            ->map(function ($cfg) {
                return array_merge([
                    'id' => null,
                    'scope_key' => '',
                    'client_id' => null,
                    'employee_type' => 'all',
                    'service_type' => 'all',
                    'timesheet_arrangement' => 'permanent',
                    'label' => 'Unnamed Policy',
                    'fixed_monthly_hours' => null,
                    'daily_regular_hours' => 8.00,
                    'max_hours_per_day' => 24.00,
                    'max_overtime_hours_monthly' => 15.00,
                    'require_overtime_pre_approval' => true,
                    'require_weekend_holiday_pre_approval' => true,
                    'allow_wfh' => true,
                    'allow_future_entries' => false,
                    'submission_deadline_day' => 29,
                    'close_after_days' => 0,
                    'description' => null,
                ], (array) $cfg);
            })
            ->values()
            ->all();

        $this->loading = false;
    }

    protected function loadClients(): void
    {
        $res = Api::get('/client/list', ['per_page' => 200, 'is_active' => 1]);
        $this->clients = $res['ok'] ? ($res['data']['data'] ?? []) : [];
    }

    public function loadEmployees(): void
    {
        $this->employeesLoading = true;
        $params = ['per_page' => 100, 'is_active' => 1];
        if ($this->employeeSearch !== '') {
            $params['search'] = $this->employeeSearch;
        }

        $res = Api::get('/employee/list', $params);
        $this->employees = $res['ok'] ? ($res['data']['data'] ?? []) : [];
        $this->employeesLoading = false;
    }

    public function updatedEmployeeSearch(): void
    {
        $this->loadEmployees();
    }

    public function openCreate(): void
    {
        $this->error = null;
        $this->form = [
            'client_id' => '',
            'employee_type' => 'all',
            'service_type' => 'contractor',
            'timesheet_arrangement' => 'client_contractor_160',
            'label' => '',
            'fixed_monthly_hours' => '160.00',
            'daily_regular_hours' => '8.00',
            'max_hours_per_day' => '24.00',
            'max_overtime_hours_monthly' => '15.00',
            'require_overtime_pre_approval' => true,
            'require_weekend_holiday_pre_approval' => true,
            'allow_wfh' => true,
            'allow_future_entries' => false,
            'submission_deadline_day' => 29,
            'close_after_days' => 0,
            'description' => '',
        ];
        $this->savePassword = '';
        $this->showCreate = true;
    }

    public function closeCreate(): void
    {
        $this->showCreate = false;
        $this->savePassword = '';
    }

    public function submitCreate(): void
    {
        $this->error = null;

        if (trim($this->form['label'] ?? '') === '') {
            $this->error = 'Policy label is required.';
            return;
        }
        if ($this->savePassword === '') {
            $this->error = 'Enter your password to confirm.';
            return;
        }

        $this->saving = true;
        $payload = $this->form;
        $payload['password'] = $this->savePassword;
        if (($payload['client_id'] ?? '') === '') {
            $payload['client_id'] = null;
        }
        if (($payload['fixed_monthly_hours'] ?? '') === '') {
            $payload['fixed_monthly_hours'] = null;
        }

        $res = Api::post('/admin/timesheet-config/create', $payload);
        $this->saving = false;

        if (! $res['ok']) {
            $this->error = collect($res['errors'] ?? [])->flatten()->first() ?: ($res['message'] ?? 'Failed to create policy.');
            return;
        }

        $this->closeCreate();
        $this->flash = 'Timesheet policy created.';
        $this->load();
    }

    public function openEdit(int $id): void
    {
        $cfg = collect($this->configs)->firstWhere('id', $id);
        if (! $cfg) return;

        $this->form = [
            'id' => $cfg['id'],
            'label' => $cfg['label'] ?? '',
            'timesheet_arrangement' => $cfg['timesheet_arrangement'] ?? 'permanent',
            'fixed_monthly_hours' => $cfg['fixed_monthly_hours'] ?? '',
            'daily_regular_hours' => (float) ($cfg['daily_regular_hours'] ?? 8),
            'max_hours_per_day' => (float) ($cfg['max_hours_per_day'] ?? 24),
            'max_overtime_hours_monthly' => (float) ($cfg['max_overtime_hours_monthly'] ?? 15),
            'require_overtime_pre_approval' => (bool) ($cfg['require_overtime_pre_approval'] ?? true),
            'require_weekend_holiday_pre_approval' => (bool) ($cfg['require_weekend_holiday_pre_approval'] ?? true),
            'allow_wfh' => (bool) ($cfg['allow_wfh'] ?? true),
            'allow_future_entries' => (bool) ($cfg['allow_future_entries'] ?? false),
            'submission_deadline_day' => (int) ($cfg['submission_deadline_day'] ?? 29),
            'close_after_days' => (int) ($cfg['close_after_days'] ?? 0),
            'description' => $cfg['description'] ?? '',
        ];
        $this->savePassword = '';
        $this->error = null;
        $this->showEdit = true;
    }

    public function closeEdit(): void
    {
        $this->showEdit = false;
        $this->form = [];
        $this->savePassword = '';
    }

    public function save(): void
    {
        $this->error = null;

        if ($this->savePassword === '') {
            $this->error = 'Enter your password to confirm.';
            return;
        }

        $this->saving = true;
        $res = Api::put('/admin/timesheet-config/update', [
            'password' => $this->savePassword,
            'configs' => [$this->form],
        ]);
        $this->saving = false;

        if (! $res['ok']) {
            $this->error = collect($res['errors'] ?? [])->flatten()->first() ?: ($res['message'] ?? 'Save failed.');
            return;
        }

        $this->closeEdit();
        $this->flash = 'Timesheet policy updated.';
        $this->load();
    }

    public function openAssign(int $userId, string $name, $currentConfigId): void
    {
        $this->error = null;
        $this->assignUserId = $userId;
        $this->assignUserName = $name;
        $this->assignConfigId = $currentConfigId ? (string) $currentConfigId : '';
        $this->showAssign = true;
    }

    public function closeAssign(): void
    {
        $this->showAssign = false;
        $this->assignUserId = null;
    }

    public function submitAssign(): void
    {
        $this->error = null;

        $res = Api::post('/admin/timesheet-config/assign-employee', [
            'user_id' => $this->assignUserId,
            'timesheet_config_id' => $this->assignConfigId !== '' ? (int) $this->assignConfigId : null,
        ]);

        if (! $res['ok']) {
            $this->error = $res['message'] ?? 'Failed to assign policy.';
            return;
        }

        $this->closeAssign();
        $this->flash = 'Policy assigned to ' . $this->assignUserName . '.';
        $this->loadEmployees();
    }

    public static function arrangementLabel(string $arrangement): string
    {
        return match ($arrangement) {
            'permanent' => 'Permanent (160h Fixed)',
            'client_contractor_160' => 'Client Contractor (160h Fixed)',
            'general_contractor' => 'General Contractor (Actual)',
            default => ucfirst(str_replace('_', ' ', $arrangement)),
        };
    }

    public static function arrangementTone(string $arrangement): string
    {
        return match ($arrangement) {
            'permanent' => 'blue',
            'client_contractor_160' => 'gold',
            'general_contractor' => 'purple',
            default => 'muted',
        };
    }

    public function policyNameFor(?int $configId): string
    {
        if (! $configId) return 'Automatic';
        $found = collect($this->configs)->firstWhere('id', $configId);
        return $found['label'] ?? 'Custom #' . $configId;
    }

    public function render()
    {
        return view('livewire.director.timesheet-config-page')
            ->layout('layouts.portal', ['title' => 'Timesheet Policy', 'breadcrumb' => 'Timesheet Policy']);
    }
}