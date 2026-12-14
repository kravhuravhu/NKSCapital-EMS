<?php

namespace App\Livewire\Manager;

use App\Livewire\Concerns\HasFlashMessages;
use App\Support\Api;
use Livewire\Component;

class OvertimeApprovals extends Component
{
    use HasFlashMessages;
    use \App\Livewire\Concerns\SelectOvertimeDates;

    public bool $loading = true;
    public ?string $error = null;
    public ?string $flash = null;

    public string $month = '';
    public string $statusFilter = '';

    public array $rows = [];
    public array $employees = [];
    public array $projects = [];

    public array $selectedRequests = [];
    public bool $showApprove = false;
    public ?int $approveId = null;
    public string $approveEmployee = '';
    public string $approveRegularCap = '';
    public string $approveComment = '';

    public bool $showReject = false;
    public ?int $rejectId = null;
    public string $rejectEmployee = '';
    public string $rejectComment = '';

    public bool $showGrant = false;
    public array $grantForm = [];

    public bool $showRevoke = false;
    public ?int $revokeId = null;
    public string $revokeEmployee = '';

    public function mount(): void
    {
        $this->month = now()->format('Y-m');
    }

    public function load(): void
    {
        $this->selectedRequests = [];
        $this->loading = true;
        $this->error = null;

        $params = ['per_page' => 50];
        if ($this->month !== '') {
            $params['month_year'] = $this->month . '-01';
        }
        if ($this->statusFilter !== '') {
            $params['status'] = $this->statusFilter;
        }

        $res = Api::get('/timesheet/overtime/team', $params);
        if (! $res['ok']) {
            $this->error = $res['message'] ?? 'Unable to load overtime authorizations.';
            $this->loading = false;
            return;
        }

        $this->rows = $res['data']['data'] ?? [];

        if (empty($this->employees)) {
            $empRes = Api::get('/employee/list', ['per_page' => 200, 'is_active' => 1]);
            if ($empRes['ok']) {
                $this->employees = collect($empRes['data']['data'] ?? [])
                    ->filter(fn ($u) => (int) ($u['id'] ?? 0) !== (int) auth()->id())
                    ->values()
                    ->all();
            }
        }

        if (empty($this->projects)) {
            $projRes = Api::get('/project/list', ['per_page' => 200]);
            if ($projRes['ok']) {
                $this->projects = $projRes['data']['data'] ?? [];
            }
        }

        $this->loading = false;
    }

    public function updatedMonth(): void
    {
        $this->load();
    }

    public function selectStatus(string $status): void
    {
        $this->statusFilter = $status;
        $this->load();
    }

    public function getStatsProperty(): array
    {
        $all = collect($this->rows);

        return [
            'pending' => $all->where('status', 'pending')->count(),
            'approved' => $all->where('status', 'approved')->count(),
            'ot_hours' => (float) $all->where('status', 'approved')->sum('approved_hours'),
            'wh_hours' => (float) $all->where('status', 'approved')->sum('weekend_holiday_hours'),
        ];
    }

    public function openApprove(int $id): void
    {
        $row = collect($this->rows)->firstWhere('id', $id);
        if (! $row) return;

        $this->error = null;
        $this->approveId = $id;
        $dates = ($row['status'] ?? '') === 'approved' ? ($row['approved_dates'] ?? []) : ($row['requested_dates'] ?? []);
        $this->setOvertimeDates($dates);
        if (! $this->overtimeDates) {
            $this->addOvertimeDate();
        }
        $this->approveEmployee = trim(($row['user']['first_name'] ?? '') . ' ' . ($row['user']['last_name'] ?? ''));
        $this->approveRegularCap = $row['regular_hours_cap'] !== null ? (string) $row['regular_hours_cap'] : '';
        $this->approveComment = '';
        $this->showApprove = true;
    }

    public function closeApprove(): void
    {
        $this->showApprove = false;
        $this->approveId = null;
    }

    public function approveSelected(): void
    {
        $ids = array_unique(array_map('intval', $this->selectedRequests));
        $pending = collect($this->rows)->where('status', 'pending')->whereIn('id', $ids);
        if (! $ids || count($ids) !== $pending->count()) {
            $this->error = 'Select current pending requests.';
            return;
        }

        $approved = 0;
        foreach ($pending as $row) {
            $dates = [];
            foreach ($row['requested_dates'] ?? [] as $date => $hours) {
                $dates[] = ['date' => $date, 'hours' => $hours];
            }
            $response = Api::post('/timesheet/overtime/approve', [
                'authorization_id' => $row['id'],
                'pending_only' => true,
                'dates' => $dates,
            ]);
            if (! $response['ok']) {
                $this->load();
                $this->error = "Approved {$approved} before stopping. " . ($response['message'] ?? 'Review remaining requests.');
                return;
            }
            $approved++;
        }
        $this->load();
        $this->flash = "Approved {$approved} requests.";
    }

    public function submitApprove(): void
    {
        $this->error = null;

        $res = Api::post('/timesheet/overtime/approve', [
            'authorization_id' => $this->approveId,
            'dates' => $this->overtimeDates,
            'regular_hours_cap' => $this->approveRegularCap !== '' ? (float) $this->approveRegularCap : null,
            'comment' => $this->approveComment ?: null,
        ]);

        if (! $res['ok']) {
            $this->error = collect($res['errors'] ?? [])->flatten()->first() ?: ($res['message'] ?? 'Approval failed.');
            return;
        }

        $this->closeApprove();
        $this->flash = 'Overtime & weekend/holiday pre-approval saved.';
        $this->load();
    }

    public function openReject(int $id): void
    {
        $row = collect($this->rows)->firstWhere('id', $id);
        $this->error = null;
        $this->rejectId = $id;
        $this->rejectEmployee = $row ? trim(($row['user']['first_name'] ?? '') . ' ' . ($row['user']['last_name'] ?? '')) : '';
        $this->rejectComment = '';
        $this->showReject = true;
    }

    public function closeReject(): void
    {
        $this->showReject = false;
        $this->rejectId = null;
    }

    public function submitReject(): void
    {
        $this->error = null;

        if (trim($this->rejectComment) === '') {
            $this->error = 'Provide a reason for declining.';
            return;
        }

        $res = Api::post('/timesheet/overtime/reject', [
            'authorization_id' => $this->rejectId,
            'comment' => $this->rejectComment,
        ]);

        if (! $res['ok']) {
            $this->error = $res['message'] ?? 'Failed to decline.';
            return;
        }

        $this->closeReject();
        $this->flash = 'Pre-approval request declined.';
        $this->load();
    }

    public function openGrant(): void
    {
        $this->error = null;
        $this->grantForm = [
            'user_id' => '',
            'project_id' => '',
            'regular_hours_cap' => '',
            'comment' => '',
        ];
        $this->showGrant = true;
        $this->setOvertimeDates();
    }

    public function closeGrant(): void
    {
        $this->showGrant = false;
    }

    public function submitGrant(): void
    {
        $this->error = null;

        if (empty($this->grantForm['user_id'])) {
            $this->error = 'Select an employee.';
            return;
        }

        $res = Api::post('/timesheet/overtime/grant', [
            'user_id' => $this->grantForm['user_id'],
            'project_id' => $this->grantForm['project_id'] ?: null,
            'month_year' => $this->month . '-01',
            'dates' => $this->overtimeDates,
            'regular_hours_cap' => $this->grantForm['regular_hours_cap'] !== '' ? (float) $this->grantForm['regular_hours_cap'] : null,
            'comment' => $this->grantForm['comment'] ?: null,
        ]);

        if (! $res['ok']) {
            $this->error = collect($res['errors'] ?? [])->flatten()->first() ?: ($res['message'] ?? 'Failed to save cap.');
            return;
        }

        $this->closeGrant();
        $this->flash = 'Employee overtime & hour cap saved.';
        $this->load();
    }

    public function openRevoke(int $id): void
    {
        $row = collect($this->rows)->firstWhere('id', $id);
        $this->error = null;
        $this->revokeId = $id;
        $this->revokeEmployee = $row ? trim(($row['user']['first_name'] ?? '') . ' ' . ($row['user']['last_name'] ?? '')) : '';
        $this->showRevoke = true;
    }

    public function closeRevoke(): void
    {
        $this->showRevoke = false;
        $this->revokeId = null;
    }

    public function confirmRevoke(): void
    {
        if (! $this->revokeId) return;

        $res = Api::post('/timesheet/overtime/revoke/' . $this->revokeId);
        if (! $res['ok']) {
            $this->error = $res['message'] ?? 'Failed to revoke.';
            return;
        }

        $this->closeRevoke();
        $this->flash = 'Pre-approval revoked.';
        $this->load();
    }

    public static function statusTone(string $status): string
    {
        return match ($status) {
            'approved' => 'success',
            'pending'  => 'gold',
            'rejected' => 'red',
            'revoked'  => 'muted',
            default    => 'muted',
        };
    }

    public function render()
    {
        return view('livewire.manager.overtime-approvals')
            ->layout('layouts.portal', ['title' => 'Overtime & Hour Caps', 'breadcrumb' => 'Overtime & Caps']);
    }
}