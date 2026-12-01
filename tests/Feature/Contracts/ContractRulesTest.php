<?php

namespace Tests\Feature\Contracts;

use App\Models\Contract;
use App\Models\Notification;
use App\Services\ContractService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\MakesFixtures;
use Tests\TestCase;

class ContractRulesTest extends TestCase
{
    use RefreshDatabase, MakesFixtures;

    private function service(): ContractService
    {
        return app(ContractService::class);
    }

    private function renewal(Contract $old, $actor): Contract
    {
        return $this->service()->renewContract($old, ['effective_date' => '2027-01-01', 'expiry_date' => '2027-12-31'], $actor);
    }

    public function test_renewing_keeps_the_current_contract_active_until_the_new_one_is_signed(): void
    {
        $admin = $this->makeUser('admin');
        $employee = $this->makeUser();
        $old = $this->makeContract($employee, ['salary_annual' => 300000]);

        $new = $this->renewal($old, $admin);

        $this->assertSame('pending_signature', $new->status);
        $this->assertSame('active', $old->fresh()->status);     // no gap without an active contract
        $this->assertSame(1, Contract::active()->where('user_id', $employee->id)->count());
    }

    public function test_signing_activates_the_renewal_and_retires_the_old_contract(): void
    {
        Storage::fake('local');
        $admin = $this->makeUser('admin');
        $employee = $this->makeUser();
        $old = $this->makeContract($employee);
        $new = $this->renewal($old, $admin);

        $this->service()->signContract($new, UploadedFile::fake()->create('signed.pdf', 10, 'application/pdf'), $employee);

        $this->assertSame('active', $new->fresh()->status);
        $this->assertSame('renewed', $old->fresh()->status);
        $this->assertSame(1, Contract::active()->where('user_id', $employee->id)->count());
        Storage::disk('local')->assertExists($new->fresh()->signed_file_path);
    }

    public function test_only_an_active_contract_can_be_renewed_and_only_once_at_a_time(): void
    {
        $admin = $this->makeUser('admin');
        $employee = $this->makeUser();
        $old = $this->makeContract($employee);
        $this->renewal($old, $admin);

        try {
            $this->renewal($old->fresh(), $admin);
            $this->fail('A second renewal should have been refused.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('already waiting', $e->getMessage());
        }

        $this->expectExceptionMessage('Only an active contract');
        $this->renewal($this->makeContract($this->makeUser(), ['status' => 'terminated']), $admin);
    }

    public function test_status_changes_follow_the_allowed_paths(): void
    {
        $admin = $this->makeUser('admin');
        $contract = $this->makeContract($this->makeUser());

        try {
            $this->service()->updateStatus($this->makeContract($this->makeUser(), ['status' => 'terminated']), 'active', [], $admin);
            $this->fail('A terminated contract must not be reactivated.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('cannot be changed', $e->getMessage());
        }

        $done = $this->service()->updateStatus($contract, 'terminated', ['reason' => 'Resigned'], $admin);
        $this->assertSame('terminated', $done->status);
    }

    public function test_a_contract_that_is_not_waiting_for_signature_cannot_be_signed(): void
    {
        Storage::fake('local');

        $this->expectExceptionMessage('waiting for signature');
        $this->service()->signContract(
            $this->makeContract($this->makeUser(), ['status' => 'terminated']),
            UploadedFile::fake()->create('signed.pdf', 10, 'application/pdf'),
            $this->makeUser()
        );
    }

    public function test_new_uploads_go_to_private_storage(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $admin = $this->makeUser('admin');
        $employee = $this->makeUser();

        $contract = $this->service()->uploadContract($employee, UploadedFile::fake()->create('c.pdf', 10, 'application/pdf'), [
            'effective_date' => '2026-12-01',
        ], $admin);

        Storage::disk('local')->assertExists($contract->file_path);
        Storage::disk('public')->assertMissing($contract->file_path);
    }

    public function test_an_expired_contract_tells_hr_when_the_person_has_none_left(): void
    {
        $hr = $this->makeUser('admin');
        $employee = $this->makeUser();
        $this->makeContract($employee, ['expiry_date' => '2026-11-01']);

        $this->service()->sendExpiryAlerts();

        $this->assertSame(1, Notification::where('user_id', $hr->id)->where('type', 'CONTRACT_AUTO_EXPIRED')->count());
    }
}
