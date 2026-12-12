<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;

class AuditService
{
    protected const LOCK_ROW_ID = 1;
    private const CANONICAL_PREFIX = 'v2:';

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
            DB::table('audit_chain_locks')->insertOrIgnore(['id' => self::LOCK_ROW_ID]);
            DB::table('audit_chain_locks')->where('id', self::LOCK_ROW_ID)->lockForUpdate()->first();

            $lastLog = AuditLog::orderByDesc('id')->lockForUpdate()->first();
            $previousHash = $lastLog ? $lastLog->chain_hash : '0';

            $userId = $userId ?? Auth::id();
            $ipAddress = $ipAddress ?? Request::ip();
            $userAgent = $userAgent ?? Request::userAgent();
            $timestamp = now()->startOfSecond();
            $severity = $severity ?? self::severityFromLogType($logType);
            $environment = app()->environment();

            $payloadHash = self::canonicalHash([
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
        $brokenAt = null;
        $failure = null;
        $checked = 0;

        foreach ($logs as $log) {
            $checked++;
            $failure = self::rowFailure($log, $previousHash);

            if ($failure !== null) {
                $brokenAt = $log->id;
                break;
            }

            $previousHash = $log->chain_hash;
        }

        return [
            'is_valid' => $failure === null,
            'total_logs' => $logs->count(),
            'checked_logs' => $checked,
            'broken_at' => $brokenAt,
            'failure' => $failure,
            'verified_at' => now()->toIso8601String(),
        ];
    }

    private static function rowFailure(AuditLog $log, string $previousHash): ?string
    {
        if ($log->previous_hash !== $previousHash) {
            return 'previous_hash';
        }

        if (! hash_equals(hash('sha256', $previousHash . $log->payload_hash), $log->chain_hash)) {
            return 'chain_hash';
        }

        $canonical = str_starts_with($log->payload_hash, self::CANONICAL_PREFIX);
        $fields = [
            'previous_hash' => $log->previous_hash,
            'user_id' => $log->user_id,
            'ip_address' => $log->ip_address,
            'action' => $log->action,
            'log_type' => $log->log_type,
            'severity' => $log->severity,
            'http_status' => $log->http_status,
            'table_name' => $log->table_name,
            'record_id' => $log->record_id,
            'old_values' => self::readValues($log, 'old_values', $canonical),
            'new_values' => self::readValues($log, 'new_values', $canonical),
            'user_agent' => $log->user_agent,
            'timestamp' => $log->timestamp,
        ];

        if ($canonical) {
            try {
                $expected = self::canonicalHash($fields);
            } catch (\JsonException) {
                return 'payload_hash';
            }
        } else {
            // Use the original payload format for entries already on record.
            $fields['timestamp'] = $log->timestamp->format('Y-m-d\TH:i:s.uP');
            $json = json_encode($fields);
            if ($json === false) {
                return 'payload_hash';
            }
            $expected = hash('sha256', $json);
        }

        return hash_equals($expected, $log->payload_hash) ? null : 'payload_hash';
    }

    private static function readValues(AuditLog $log, string $column, bool $canonical): mixed
    {
        if ($canonical) {
            // Decode objects as objects so {} and [] stay distinct.
            $raw = $log->getRawOriginal($column);

            return $raw === null ? null : json_decode($raw);
        }

        $value = $log->{$column};

        return is_string($value) ? json_decode($value, true) : $value;
    }

    private static function canonicalHash(array $fields): string
    {
        // Match the database wall time, at the precision written by Eloquent.
        $fields['timestamp'] = $fields['timestamp']->format('Y-m-d H:i:s.u');

        // Apply PHP's JSON value conversion once before sorting objects. The
        // database may reorder object keys, but list order carries meaning.
        $json = json_encode($fields, JSON_THROW_ON_ERROR);
        $normalized = self::sortObjects(json_decode($json, false, 512, JSON_THROW_ON_ERROR));

        return self::CANONICAL_PREFIX . hash('sha256', json_encode($normalized, JSON_THROW_ON_ERROR));
    }

    private static function sortObjects(mixed $value): mixed
    {
        if (is_object($value)) {
            $members = get_object_vars($value);
            ksort($members, SORT_STRING);

            return (object) array_map(self::sortObjects(...), $members);
        }

        return is_array($value) ? array_map(self::sortObjects(...), $value) : $value;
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