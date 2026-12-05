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

    public bool $showEdit = false;
    public array $form = [];
    public string $savePassword = '';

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

        $this->configs = $res['data'] ?? [];
        $this->loading = false;
    }

    public function openEdit(int $id): void
    {
        $cfg = collect($this->configs)->firstWhere('id', $id);
        if (! $cfg) return;

        $this->form = [
            'id' => $cfg['id'],
            'label' => $cfg['label'] ?? '',
            'daily_regular_hours' => (float) ($cfg['daily_regular_hours'] ?? 8),
            'max_hours_per_day' => (float) ($cfg['max_hours_per_day'] ?? 24),
            'max_regular_hours_monthly' => $cfg['max_regular_hours_monthly'] ?? '',
            'max_overtime_hours_monthly' => (float) ($cfg['max_overtime_hours_monthly'] ?? 15),
            'require_overtime_pre_approval' => (bool) ($cfg['require_overtime_pre_approval'] ?? true),
            'allow_weekend_overtime' => (bool) ($cfg['allow_weekend_overtime'] ?? true),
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

    public function render()
    {
        return view('livewire.director.timesheet-config-page')
            ->layout('layouts.portal', ['title' => 'Timesheet Policy', 'breadcrumb' => 'Timesheet Policy']);
    }
}