<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;

class AuditService
{
    protected const LOCK_ROW_ID = 1;

    public static function log(
        string $action,
        string $tableName,
        int $recordId,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?int $userId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        string $logType = 'info',
        ?int $httpStatus = null,
        ?string $requestMethod = null,
        ?string $requestPath = null,
        ?string $requestId = null,
        ?int $durationMs = null,
        ?string $errorMessage = null,
        ?string $errorTrace = null,
        ?int $responseStatus = null,
        ?int $responseSize = null,
        ?int $memoryPeakKb = null,
        bool $isSlow = false,
        ?string $severity = null,
        ?string $sessionId = null,
        ?int $impersonatedByUserId = null
    ): AuditLog {
        $impersonatedByUserId = $impersonatedByUserId ?? self::resolveImpersonatedBy();
        $allowedLogTypes = ['success', 'error', 'warning', 'info'];
        if (!in_array($logType, $allowedLogTypes, true)) {
            $severity = $severity ?? ($logType === 'critical' ? 'critical' : 'info');
            $logType = 'error';
        }

        return DB::transaction(function () use (
            $action, $tableName, $recordId, $oldValues, $newValues, $userId,
            $ipAddress, $userAgent, $logType, $httpStatus, $requestMethod,
            $requestPath, $requestId, $durationMs, $errorMessage, $errorTrace,
            $responseStatus, $responseSize, $memoryPeakKb, $isSlow, $severity,
            $sessionId, $impersonatedByUserId
        ) {
            DB::table('audit_chain_locks')->where('id', self::LOCK_ROW_ID)->lockForUpdate()->first();

            $lastLog = AuditLog::orderBy('id', 'desc')->first();
            $previousHash = $lastLog ? $lastLog->chain_hash : '0';

            $userId = $userId ?? Auth::id();
            $ipAddress = $ipAddress ?? Request::ip();
            $userAgent = $userAgent ?? Request::userAgent();
            $timestamp = now();
            $severity = $severity ?? self::severityFromLogType($logType);
            $environment = app()->environment();

            $payload = self::buildPayload([
                'previous_hash' => $previousHash,
                'user_id' => $userId,
                'ip_address' => $ipAddress,
                'action' => $action,
                'log_type' => $logType,
                'severity' => $severity,
                'http_status' => $httpStatus,
                'table_name' => $tableName,
                'record_id' => $recordId,
                'old_values' => $oldValues,
                'new_values' => $newValues,
                'user_agent' => $userAgent,
                'timestamp' => $timestamp,
            ]);

            $payloadHash = hash('sha256', $payload);
            $chainHash = hash('sha256', $previousHash . $payloadHash);

            // Pass arrays directly — AuditLog::$casts handles JSON encoding once
            return AuditLog::create([
                'previous_hash' => $previousHash,
                'payload_hash' => $payloadHash,
                'chain_hash' => $chainHash,
                'timestamp' => $timestamp,
                'user_id' => $userId,
                'ip_address' => $ipAddress,
                'action' => $action,
                'log_type' => $logType,
                'severity' => $severity,
                'http_status' => $httpStatus,
                'response_status' => $responseStatus ?? $httpStatus,
                'response_size' => $responseSize,
                'memory_peak_kb' => $memoryPeakKb,
                'is_slow' => $isSlow,
                'duration_ms' => $durationMs,
                'environment' => $environment,
                'table_name' => $tableName,
                'record_id' => $recordId,
                'old_values' => $oldValues,
                'new_values' => $newValues,
                'user_agent' => $userAgent,
                'request_method' => $requestMethod,
                'request_path' => $requestPath,
                'request_id' => $requestId,
                'session_id' => $sessionId,
                'error_message' => $errorMessage,
                'error_trace' => $errorTrace,
                'impersonated_by_user_id' => $impersonatedByUserId,
            ]);
        });
    }

    public static function logWarning(string $action, string $tableName, int $recordId = 0, ?array $context = null): AuditLog
    {
        return self::log(action: $action, tableName: $tableName, recordId: $recordId, newValues: $context, logType: 'warning', severity: 'warning');
    }

    public static function logError(string $action, string $tableName, int $recordId = 0, ?string $errorMessage = null, ?string $errorTrace = null, ?array $context = null, ?int $httpStatus = null): AuditLog
    {
        return self::log(action: $action, tableName: $tableName, recordId: $recordId, newValues: $context, logType: 'error', httpStatus: $httpStatus ?? 500, errorMessage: $errorMessage, errorTrace: $errorTrace, severity: 'error');
    }

    public static function logCritical(string $action, string $tableName, int $recordId = 0, ?array $context = null, ?string $errorMessage = null): AuditLog
    {
        return self::log(action: $action, tableName: $tableName, recordId: $recordId, newValues: $context, logType: 'error', httpStatus: 500, errorMessage: $errorMessage, severity: 'critical');
    }

    public static function verifyChain(): array
    {
        $logs = AuditLog::orderBy('id', 'asc')->get();
        $previousHash = '0';
        $isValid = true;
        $brokenAt = null;

        foreach ($logs as $log) {
            $oldValues = is_string($log->old_values) ? json_decode($log->old_values, true) : $log->old_values;
            $newValues = is_string($log->new_values) ? json_decode($log->new_values, true) : $log->new_values;

            $payload = self::buildPayload([
                'previous_hash' => $log->previous_hash,
                'user_id' => $log->user_id,
                'ip_address' => $log->ip_address,
                'action' => $log->action,
                'log_type' => $log->log_type,
                'severity' => $log->severity,
                'http_status' => $log->http_status,
                'table_name' => $log->table_name,
                'record_id' => $log->record_id,
                'old_values' => $oldValues,
                'new_values' => $newValues,
                'user_agent' => $log->user_agent,
                'timestamp' => $log->timestamp,
            ]);

            $expectedPayloadHash = hash('sha256', $payload);
            $expectedChainHash = hash('sha256', $log->previous_hash . $expectedPayloadHash);

            if ($expectedChainHash !== $log->chain_hash || $log->previous_hash !== $previousHash) {
                $isValid = false;
                $brokenAt = $log->id;
                break;
            }

            $previousHash = $log->chain_hash;
        }

        return [
            'is_valid' => $isValid,
            'total_logs' => $logs->count(),
            'broken_at' => $brokenAt,
            'verified_at' => now()->toIso8601String(),
        ];
    }

    protected static function buildPayload(array $fields): string
    {
        $fields['timestamp'] = self::formatTimestamp($fields['timestamp']);
        return json_encode($fields);
    }

    protected static function formatTimestamp(Carbon $ts): string
    {
        return $ts->format('Y-m-d\TH:i:s.uP');
    }

    protected static function severityFromLogType(string $logType): string
    {
        return match ($logType) {
            'error' => 'error',
            'warning' => 'warning',
            'success' => 'success',
            default => 'info',
        };
    }

    protected static function resolveImpersonatedBy(): ?int
    {
        if (app()->runningInConsole()) {
            return null;
        }
        $header = request()->header('X-Impersonated-By');
        return $header !== null && $header !== '' ? (int) $header : null;
    }
}