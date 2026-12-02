<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\AuditService;
use App\Services\OtpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Laravel\Sanctum\PersonalAccessToken;
use App\Models\Passkey;

class SecurityController extends Controller
{
    public function __construct(protected OtpService $otp) {}

    public function sessions(Request $request)
    {
        $user = Auth::user();
        $current = $this->currentPersonalAccessToken($request);

        $sessions = $user->tokens()
            ->orderByDesc('last_used_at')
            ->limit(10)
            ->get()
            ->map(fn (PersonalAccessToken $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'last_used_at' => $t->last_used_at?->toIso8601String(),
                'created_at' => $t->created_at?->toIso8601String(),
                'is_current' => $current !== null && $current->id === $t->id,
            ]);

        return response()->json([
            'status' => 'success',
            'data' => [
                'sessions' => $sessions,
                'total' => $sessions->count(),
                'is_session_authenticated' => $current === null,
            ],
        ], 200);
    }

    public function passwordInfo(Request $request)
    {
        $user = Auth::user();

        $lastChanged = $user->password_changed_at
            ?? $user->created_at
            ?? now();

        $daysSince = $lastChanged->diffInDays(now());

        $strength = 5;
        if ($daysSince > 90) {
            $strength = 3;
        } elseif ($daysSince > 60) {
            $strength = 4;
        }

        return response()->json([
            'status' => 'success',
            'data'   => [
                'last_changed_at'  => $lastChanged->toIso8601String(),
                'last_changed_fmt' => $lastChanged->format('d M Y'),
                'days_since'       => $daysSince,
                'strength'         => $strength,
                'strength_label'   => match ($strength) {
                    5 => 'Strong',
                    4 => 'Good',
                    3 => 'Fair',
                    default => 'Weak',
                },
                'two_factor_enabled' => (bool) $user->two_factor_enabled,
            ],
        ], 200);
    }

    public function changePassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'current_password' => 'required|string',
            'new_password'     => 'required|string|min:8|confirmed',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Validation failed',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $user = Auth::user();

        if (!Hash::check($request->current_password, $user->password)) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Current password is incorrect.',
            ], 422);
        }

        $user->password = Hash::make($request->new_password);

        if (\Schema::hasColumn('users', 'password_changed_at')) {
            $user->password_changed_at = now();
        }

        $user->save();

        $current = $this->currentPersonalAccessToken($request);
        if ($current) {
            $user->tokens()->where('id', '!=', $current->id)->delete();
        }

        AuditService::log(
            action: 'PASSWORD_CHANGED',
            tableName: 'users',
            recordId: $user->id,
            newValues: ['method' => 'self-service'],
            logType: 'success'
        );

        return response()->json([
            'status'  => 'success',
            'message' => 'Password changed. Other sessions were signed out.',
        ], 200);
    }

    /**
     * Send an Email OTP verification code to enable 2FA.
     */
    public function enableTwoFactor(Request $request)
    {
        $user = Auth::user();

        if ($user->two_factor_enabled) {
            return response()->json([
                'status' => 'success',
                'message' => 'Two-factor authentication is already enabled.',
                'data' => ['enabled' => true],
            ], 200);
        }

        $issued = $this->otp->issue($user, 'login', '2fa_enable');

        return response()->json([
            'status' => 'success',
            'message' => 'We sent a 6-digit verification code to ' . $user->email . '.',
            'data' => [
                'enabled' => false,
                'challenge_token' => $issued['challenge_token'],
                'expires_at' => $issued['expires_at']->toIso8601String(),
                'email' => $user->email,
            ],
        ], 200);
    }

    /**
     * Verify the Email OTP code and activate 2FA on the account.
     */
    public function verifyTwoFactor(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'challenge_token' => 'required|string',
            'code' => 'required|string|size:6',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Enter the 6-digit verification code.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = Auth::user();

        try {
            $verifiedUser = $this->otp->verify($request->challenge_token, $request->code);
        } catch (\RuntimeException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        if ((int) $verifiedUser->id !== (int) $user->id) {
            return response()->json(['status' => 'error', 'message' => 'Verification code does not match your account.'], 403);
        }

        $user->two_factor_enabled = true;
        $user->two_factor_confirmed_at = now();
        $user->two_factor_secret = null;
        $user->two_factor_recovery_codes = null;
        $user->save();

        AuditService::log(
            action: 'TWO_FACTOR_ENABLED',
            tableName: 'users',
            recordId: $user->id,
            newValues: ['method' => 'email_otp'],
            logType: 'success'
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Two-factor authentication enabled.',
        ], 200);
    }

    public function disableTwoFactor(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Validation failed',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $user = Auth::user();

        if (!Hash::check($request->password, $user->password)) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Password is incorrect.',
            ], 422);
        }

        $user->two_factor_secret         = null;
        $user->two_factor_recovery_codes = null;
        $user->two_factor_enabled        = false;
        $user->two_factor_confirmed_at   = null;
        $user->save();

        $this->otp->invalidateAll($user);

        AuditService::log(
            action: 'TWO_FACTOR_DISABLED',
            tableName: 'users',
            recordId: $user->id,
            logType: 'warning'
        );

        return response()->json([
            'status'  => 'success',
            'message' => 'Two-factor authentication disabled.',
        ], 200);
    }

    /**
     * Send an Email OTP challenge for an already-authenticated user performing
     * a 2FA-gated action (e.g. L2 timesheet approval or override).
     */
    public function sendOtp(Request $request)
    {
        $user = Auth::user();

        if (!$user->two_factor_enabled) {
            return response()->json([
                'status' => 'error',
                'message' => 'Two-factor authentication is not enabled. Enable Email OTP on your Security page first.',
                'requires_2fa_setup' => true,
            ], 403);
        }

        $context = $request->input('context');
        $issued = $this->otp->issue($user, 'login', is_string($context) ? $context : null);

        return response()->json([
            'status' => 'success',
            'message' => 'Verification code sent to ' . $user->email . '.',
            'data' => [
                'challenge_token' => $issued['challenge_token'],
                'expires_at' => $issued['expires_at']->toIso8601String(),
                'email' => $user->email,
            ],
        ], 200);
    }

    public function activity(Request $request)
    {
        $user     = Auth::user();
        $response = AuditLog::where('user_id', $user->id)
            ->orderByDesc('timestamp')
            ->limit(10)
            ->get()
            ->map(fn ($log) => [
                'id'         => $log->id,
                'action'     => $log->action,
                'log_type'   => $log->log_type,
                'severity'   => $log->severity,
                'ip_address' => $log->ip_address,
                'timestamp'  => $log->timestamp?->toIso8601String(),
            ]);

        return response()->json([
            'status' => 'success',
            'data'   => ['activity' => $response],
        ], 200);
    }

    /**
     * GET /api/v1/security/passkeys
     */
    public function passkeys(Request $request)
    {
        $user = Auth::user();

        $items = Passkey::where('user_id', $user->id)
            ->orderByDesc('last_used_at')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (Passkey $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'last_used_at' => $p->last_used_at?->toIso8601String(),
                'created_at' => $p->created_at?->toIso8601String(),
            ]);

        return response()->json([
            'status' => 'success',
            'data' => [
                'passkeys' => $items,
                'total' => $items->count(),
                'two_factor_enabled' => (bool) $user->two_factor_enabled,
            ],
        ], 200);
    }

    /**
     * PUT /api/v1/security/passkeys/{id}
     */
    public function renamePasskey(Request $request, int $id)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = Auth::user();
        $passkey = Passkey::where('user_id', $user->id)->findOrFail($id);
        $oldName = $passkey->name;

        $passkey->name = trim($request->name);
        $passkey->save();

        AuditService::log(
            action: 'PASSKEY_RENAMED',
            tableName: 'passkeys',
            recordId: $passkey->id,
            oldValues: ['name' => $oldName],
            newValues: ['name' => $passkey->name],
            logType: 'info'
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Passkey renamed.',
            'data' => [
                'id' => $passkey->id,
                'name' => $passkey->name,
            ],
        ], 200);
    }

    /**
     * DELETE /api/v1/security/passkeys/{id}
     */
    public function deletePasskey(Request $request, int $id)
    {
        $validator = Validator::make($request->all(), [
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Enter your password to remove this passkey.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = Auth::user();

        if (!Hash::check($request->password, $user->password)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Password is incorrect.',
            ], 422);
        }

        $passkey = Passkey::where('user_id', $user->id)->findOrFail($id);
        $snapshot = [
            'id' => $passkey->id,
            'name' => $passkey->name,
        ];

        $passkey->delete();

        AuditService::log(
            action: 'PASSKEY_DELETED',
            tableName: 'passkeys',
            recordId: $snapshot['id'],
            oldValues: $snapshot,
            logType: 'warning'
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Passkey removed.',
            'data' => [
                'remaining' => Passkey::where('user_id', $user->id)->count(),
            ],
        ], 200);
    }

    protected function currentPersonalAccessToken(Request $request): ?PersonalAccessToken
    {
        $token = $request->user()?->currentAccessToken();

        return $token instanceof PersonalAccessToken ? $token : null;
    }
}