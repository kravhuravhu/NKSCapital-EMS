<?php

namespace Tests\Feature\Assets;

use App\Models\AssetCustodyHistory;
use App\Models\Notification;
use App\Services\AssetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesFixtures;
use Tests\TestCase;

class AssetRulesTest extends TestCase
{
    use RefreshDatabase, MakesFixtures;

    private function service(): AssetService
    {
        return app(AssetService::class);
    }

    public function test_an_asset_cannot_be_loaned_to_someone_who_has_left(): void
    {
        $admin = $this->makeUser('admin');
        $gone = $this->makeUser('employee', ['is_active' => false]);

        $this->expectExceptionMessage('active employees');
        $this->service()->loanAsset($this->makeAsset(), $gone, [], $admin);
    }

    public function test_expected_return_cannot_precede_checkout(): void
    {
        $admin = $this->makeUser('admin');

        $this->expectExceptionMessage('before the checkout');
        $this->service()->loanAsset($this->makeAsset(), $this->makeUser(), [
            'checkout_date' => '2026-12-10', 'expected_return_date' => '2026-12-01',
        ], $admin);
    }

    public function test_a_loaned_asset_cannot_be_loaned_again(): void
    {
        $admin = $this->makeUser('admin');
        $asset = $this->makeAsset();
        $this->service()->loanAsset($asset, $this->makeUser(), [], $admin);

        $this->expectExceptionMessage('not available');
        $this->service()->loanAsset($asset->fresh(), $this->makeUser(), [], $admin);
    }

    public function test_marking_lost_closes_the_loan_and_tells_the_right_people(): void
    {
        $admin = $this->makeUser('admin');
        $director = $this->makeUser('director');
        $bystander = $this->makeUser('manager');
        $holderManager = $this->makeUser('manager');
        $holder = $this->makeUser('employee', ['manager_id' => $holderManager->id]);
        $asset = $this->makeAsset();

        $this->service()->loanAsset($asset, $holder, [], $admin);
        $lost = $this->service()->markLost($asset->fresh(), ['reason' => 'Not returned after leaving'], $admin);

        $this->assertSame('lost', $lost->status);
        $this->assertNull($lost->current_assignee_id);
        $this->assertSame('lost', AssetCustodyHistory::where('asset_id', $asset->id)->first()->return_condition);

        $told = Notification::where('type', 'ASSET_LOST')->pluck('user_id')->all();
        $this->assertContains($director->id, $told);
        $this->assertContains($holderManager->id, $told);
        $this->assertNotContains($bystander->id, $told);   // not every manager in the company
        $this->assertNotContains($admin->id, $told);       // the person who did it
    }

    public function test_only_a_loaned_asset_can_be_marked_lost(): void
    {
        $this->expectExceptionMessage('on loan');
        $this->service()->markLost($this->makeAsset(), ['reason' => 'x'], $this->makeUser('admin'));
    }

    public function test_repair_workflow_returns_an_asset_to_available(): void
    {
        $admin = $this->makeUser('admin');
        $asset = $this->makeAsset(['status' => 'repair_requested', 'condition' => 'damaged']);

        $this->assertSame('maintenance', $this->service()->updateRepairStatus($asset, 'start', [], $admin)->status);

        $done = $this->service()->updateRepairStatus($asset->fresh(), 'complete', ['condition' => 'good'], $admin);
        $this->assertSame('available', $done->status);
        $this->assertSame('good', $done->condition);
    }

    public function test_an_available_asset_cannot_be_put_through_repair(): void
    {
        $this->expectExceptionMessage('not being repaired');
        $this->service()->updateRepairStatus($this->makeAsset(), 'complete', [], $this->makeUser('admin'));
    }

    public function test_former_employee_assets_are_flagged_once_a_week(): void
    {
        $admin = $this->makeUser('admin');
        $holder = $this->makeUser('employee');
        $asset = $this->makeAsset();
        $this->service()->loanAsset($asset, $holder, [], $admin);   // open-ended loan: never "overdue"

        $holder->forceFill(['is_active' => false])->save();

        $this->assertSame(1, $this->service()->flagFormerEmployeeAssets());
        $this->assertSame(0, $this->service()->flagFormerEmployeeAssets());   // same week
        $this->assertSame(1, Notification::where('user_id', $admin->id)->where('type', 'ASSET_FORMER_EMPLOYEE')->count());
    }
}
