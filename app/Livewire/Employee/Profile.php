<?php

namespace App\Livewire\Employee;

use App\Services\ApprovalSignatureService;
use App\Support\Api;
use Carbon\Carbon;
use Livewire\Component;
use Livewire\WithFileUploads;
use Illuminate\Validation\ValidationException;
use App\Livewire\Concerns\HasFlashMessages;

class Profile extends Component
{
    use WithFileUploads;
    use HasFlashMessages;

    public bool $loading = true;
    public ?string $error = null;
    public ?string $flash = null;

    public ?array $profile = null;
    public array $contract = [];

    public $photo = null;
    public bool $showEdit = false;
    public array $editForm = [];

    public string $activeTab = 'personal';
    public bool $showRequestUpdate = false;
    public array $requestForm = [];

    public function mount(): void
    {
        if (session('flash')) {
            $this->flash = session('flash');
        }
        if (in_array(request()->query('tab'), ['personal', 'security'], true)) {
            $this->activeTab = request()->query('tab');
        }
    }

    public function switchTab(string $tab): void
    {
        if (in_array($tab, ['personal', 'security'], true)) {
            $this->activeTab = $tab;
        }
    }

    public function openRequestUpdate(): void
    {
        $this->error = null;
        $this->requestForm = [
            'field' => 'Legal Name',
            'requested_value' => '',
            'reason' => '',
        ];
        $this->showRequestUpdate = true;
    }

    public function closeRequestUpdate(): void
    {
        $this->showRequestUpdate = false;
    }

    public function submitRequestUpdate(): void
    {
        $this->error = null;

        if (trim($this->requestForm['requested_value'] ?? '') === '') {
            $this->error = 'Enter the updated details you need changed.';
            return;
        }

        $res = Api::post('/employee/request-update', $this->requestForm);
        if (! $res['ok']) {
            $this->error = $res['message'] ?? 'Unable to submit update request.';
            return;
        }

        $this->closeRequestUpdate();
        $this->flash = $res['message'] ?? 'Update request sent to HR.';
    }

    public function load(): void
    {
        $this->loading = true;
        $this->error = null;

        $user = auth()->user();
        $response = Api::get('/employee/profile/' . $user->id);

        if (! $response['ok']) {
            $this->error = $response['message'] ?? 'Unable to load profile.';
            $this->loading = false;
            return;
        }

        $this->profile = $response['data'] ?? null;

        $contracts = $user->contracts()->orderByDesc('effective_date')->first();

        $this->contract = $contracts ? [
            'type' => ucfirst(str_replace('_', ' ', $contracts->contract_type ?? '—')),
            'start' => $contracts->effective_date?->format('d M Y') ?? '—',
            'end' => $contracts->expiry_date?->format('d M Y') ?? '—',
            'notice' => $contracts->notice_period_days ? $contracts->notice_period_days . ' days' : '—',
            'salary' => $contracts->salary_annual
                ? 'R ' . number_format((float) $contracts->salary_annual, 2)
                : '—',
            'status' => $contracts->status ?? 'not issued',
        ] : [];

        $this->loading = false;
    }

    public function uploadPhoto(): void
    {
        if (! $this->photo) {
            return;
        }

        $this->error = null;

        $response = Api::upload('/employee/upload-photo', [], ['photo' => $this->photo]);

        if (! $response['ok']) {
            $errs = $response['errors'] ?? [];
            $this->error = collect($errs)->flatten()->first()
                ?: ($response['message'] ?? 'Photo upload failed.');
            return;
        }

        $this->flash = 'Photo updated.';
        $this->photo = null;

        session()->flash('flash', 'Photo updated.');
        $this->photo = null;
        $this->redirect(route('portal.employee.profile'), navigate: true);
        
        $this->load();
    }

    public function openEdit(): void
    {
        $this->editForm = [
            'phone' => $this->profile['phone'] ?? '',
            'address' => $this->profile['address'] ?? '',
            'emergency_contact_name' => $this->profile['emergency_contact_name'] ?? '',
            'emergency_contact_phone' => $this->profile['emergency_contact_phone'] ?? '',
        ];
        $this->showEdit = true;
    }

    public function closeEdit(): void
    {
        $this->showEdit = false;
        $this->editForm = [];
    }

    public function saveEdit(): void
    {
        $this->error = null;

        $response = Api::put('/employee/update', $this->editForm);

        if (! $response['ok']) {
            $errs = $response['errors'] ?? [];
            $this->error = collect($errs)->flatten()->first()
                ?: ($response['message'] ?? 'Update failed.');
            return;
        }

        $this->flash = 'Profile updated.';
        $this->closeEdit();
        $this->load();
    }

    /**
     * Compact tenure string. Uses absolute diffs so a future hire date does
     * not produce negative numbers, and short-circuits to "Not started"
     * when the employee has not begun yet.
     */
    public function tenure(): string
    {
        if (empty($this->profile['hire_date'])) {
            return '—';
        }

        $hire = Carbon::parse($this->profile['hire_date'])->startOfDay();

        if ($hire->isFuture()) {
            return 'Not started';
        }

        $years = (int) $hire->diffInYears(now(), true);
        $totalMonths = (int) $hire->diffInMonths(now(), true);
        $months = $totalMonths % 12;

        return trim("{$years}y {$months}m");
    }

    public function saveApprovalSignature(string $source, string $png): void
    {
        $service = app(ApprovalSignatureService::class);
        $actor = auth()->user();
        abort_unless($service->canManageOwnSignature($actor), 403);

        $this->error = null;
        $this->flash = null;

        try {
            $service->save($actor, $source, $png);
        } catch (ValidationException $exception) {
            $this->error = $exception->validator->errors()->first();
            return;
        }

        $this->flash = 'Approval signature saved.';
    }

    public function render()
    {
        $service = app(ApprovalSignatureService::class);
        $actor = auth()->user();
        $canManageSignature = $service->canManageOwnSignature($actor);
        $signature = $canManageSignature && ! $this->loading && $this->activeTab === 'personal'
            ? $service->current($actor)
            : null;

        return view('livewire.employee.profile', compact('canManageSignature', 'signature'))
            ->layout('layouts.portal', ['title' => 'My Profile', 'breadcrumb' => 'Profile']);
    }
}