<?php

namespace Tests\Feature\Audit;

use App\Models\AuditLog;
use App\Services\AuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditChainIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_entries_verify_after_json_and_timestamp_storage(): void
    {
        $this->travelTo(now()->setMicrosecond(123456));

        $first = AuditService::log('QA_AUDIT_FIRST', 'qa', 1, newValues: [
            'zebra' => ['long_key' => 1, 'a' => 2],
            'list' => [3, 1, 2],
            'blank' => (object) [],
            'a' => 4,
        ]);
        $second = AuditService::log('QA_AUDIT_SECOND', 'qa', 2, oldValues: []);

        $this->assertSame($first->chain_hash, $second->previous_hash);
        $result = AuditService::verifyChain();
        $this->assertTrue($result['is_valid']);
        $this->assertSame(2, $result['checked_logs']);
    }

    public function test_verification_reports_payload_changes_without_rewriting_history(): void
    {
        $first = AuditService::log('QA_AUDIT_FIRST', 'qa', 1, newValues: ['list' => [1, 2, 3]]);
        $second = AuditService::log('QA_AUDIT_SECOND', 'qa', 2);

        // Only this disposable test row simulates a changed payload.
        DB::table('audit_logs')->where('id', $first->id)->update([
            'new_values' => json_encode(['list' => [3, 2, 1]], JSON_THROW_ON_ERROR),
        ]);

        $result = AuditService::verifyChain();
        $this->assertFalse($result['is_valid']);
        $this->assertSame($first->id, $result['broken_at']);
        $this->assertSame('payload_hash', $result['failure']);
        $this->assertSame(1, $result['checked_logs']);
        $this->assertSame(2, $result['total_logs']);
        $this->assertSame($first->payload_hash, $first->fresh()->payload_hash);
        $this->assertSame($second->chain_hash, $second->fresh()->chain_hash);
    }

    public function test_untouched_legacy_row_can_still_verify(): void
    {
        $fields = [
            'previous_hash' => '0',
            'user_id' => null,
            'ip_address' => null,
            'action' => 'QA_AUDIT_LEGACY',
            'log_type' => 'info',
            'severity' => 'info',
            'http_status' => null,
            'table_name' => 'qa',
            'record_id' => 1,
            'old_values' => null,
            'new_values' => null,
            'user_agent' => null,
            'timestamp' => now()->startOfSecond(),
        ];
        $legacy = $fields;
        $legacy['timestamp'] = $fields['timestamp']->format('Y-m-d\TH:i:s.uP');
        $payloadHash = hash('sha256', json_encode($legacy, JSON_THROW_ON_ERROR));
        AuditLog::create($fields + [
            'payload_hash' => $payloadHash,
            'chain_hash' => hash('sha256', '0' . $payloadHash),
        ]);

        $this->assertTrue(AuditService::verifyChain()['is_valid']);
    }
}
