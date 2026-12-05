<?php

namespace App\Livewire\Employee;

use App\Livewire\Concerns\HasFlashMessages;
use App\Support\Api;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Component;

class Security extends Component
{
    use HasFlashMessages;

    public bool $loading = true;
    public ?string $error = null;
    public ?string $flash = null;

    public array $passwordInfo = [];
    public array $sessions = [];
    public array $activity = [];

    public bool $showPassword = false;
    public string $currentPassword = '';
    public string $newPassword = '';
    public string $newPasswordConfirm = '';

    public bool $show2fa = false;
    public bool $autoOpen2fa = false;
    public string $twoFactorChallengeToken = '';
    public string $twoFactorSentTo = '';
    public string $twoFactorCode = '';
    public string $disablePassword = '';
    public bool $enabling2fa = false;
    public bool $verifying2fa = false;

    public array $passkeys = [];
    public int $passkeyCount = 0;
    public bool $showPasskey = false;
    public string $passkeyStep = 'confirm';
    public string $passkeyName = '';
    public string $passkeyPassword = '';

    public bool $showRenamePasskey = false;
    public ?int $renamePasskeyId = null;
    public string $renamePasskeyName = '';

    public bool $showDeletePasskey = false;
    public ?int $deletePasskeyId = null;
    public string $deletePasskeyLabel = '';
    public string $deletePasskeyPassword = '';

    public bool $embedded = false;

    public function mount(): void
    {
        if (session('error')) {
            $this->error = session('error');
        }
        if (session('flash')) {
            $this->flash = session('flash');
        }

        if (request()->query('setup') === '2fa' && ! auth()->user()?->two_factor_enabled) {
            $this->autoOpen2fa = true;
        }
    }

    public function load(): void
    {
        $this->loading = true;
        $this->error = null;

        try {
            $info = Api::get('/security/password-info');
            if ($info['ok']) {
                $this->passwordInfo = $info['data'] ?? [];
            }

            $sessions = Api::get('/security/sessions');
            if ($sessions['ok']) {
                $this->sessions = $sessions['data']['sessions'] ?? [];
            }

            $activity = Api::get('/security/activity');
            if ($activity['ok']) {
                $this->activity = $activity['data']['activity'] ?? [];
            }

            $passkeys = Api::get('/security/passkeys');

            if ($passkeys['ok']) {
                $this->passkeys = $passkeys['data']['passkeys'] ?? [];
                $this->passkeyCount = (int) (
                    $passkeys['data']['total'] ?? count($this->passkeys)
                );
            } else {
                $this->passkeys = [];

                $user = auth()->user();

                $this->passkeyCount = $user && method_exists($user, 'passkeys')
                    ? $user->passkeys()->count()
                    : 0;
            }
        } finally {
            $this->loading = false;
        }

        if ($this->autoOpen2fa) {
            $this->autoOpen2fa = false;
            $this->open2fa();
        }
    }

    public function openPassword(): void
    {
        $this->currentPassword = '';
        $this->newPassword = '';
        $this->newPasswordConfirm = '';
        $this->showPassword = true;
    }

    public function closePassword(): void
    {
        $this->showPassword = false;
    }

    public function submitPassword(): void
    {
        $this->error = null;

        if (strlen($this->newPassword) < 8) {
            $this->error = 'New password must be at least 8 characters.';
            return;
        }

        if ($this->newPassword !== $this->newPasswordConfirm) {
            $this->error = 'Passwords do not match.';
            return;
        }

        $response = Api::post('/security/password/change', [
            'current_password' => $this->currentPassword,
            'new_password' => $this->newPassword,
            'new_password_confirmation' => $this->newPasswordConfirm,
        ]);

        if (! $response['ok']) {
            $errs = $response['errors'] ?? [];
            $this->error = collect($errs)->flatten()->first()
                ?: ($response['message'] ?? 'Password change failed.');
            return;
        }

        $this->flash = $response['message'] ?? 'Password changed.';
        $this->closePassword();
        $this->load();
    }

    public function open2fa(): void
    {
        $this->error = null;
        $this->twoFactorChallengeToken = '';
        $this->twoFactorSentTo = '';
        $this->disablePassword = '';
        $this->twoFactorCode = '';
        $this->show2fa = true;

        if (! ($this->passwordInfo['two_factor_enabled'] ?? false)) {
            $this->send2faCode();
        }
    }

    public function send2faCode(): void
    {
        $this->enabling2fa = true;
        $this->error = null;

        $response = Api::post('/security/2fa/enable');

        if ($response['ok']) {
            $this->twoFactorChallengeToken = $response['data']['challenge_token'] ?? '';
            $this->twoFactorSentTo = $response['data']['email'] ?? (auth()->user()->email ?? '');
        } else {
            $this->error = $response['message'] ?? 'Unable to send verification code.';
        }

        $this->enabling2fa = false;
    }

    public function resend2faCode(): void
    {
        $this->twoFactorCode = '';
        $this->send2faCode();

        if (! $this->error) {
            $this->flash = 'A new 6-digit verification code was sent to your email.';
        }
    }

    public function close2fa(): void
    {
        $this->show2fa = false;
        $this->twoFactorChallengeToken = '';
        $this->twoFactorSentTo = '';
        $this->twoFactorCode = '';
        $this->disablePassword = '';
    }

    public function verify2fa(): void
    {
        $this->error = null;

        if (strlen($this->twoFactorCode) !== 6 || ! ctype_digit($this->twoFactorCode)) {
            $this->error = 'Enter the 6-digit code sent to your email.';
            return;
        }

        $this->verifying2fa = true;

        $response = Api::post('/security/2fa/verify', [
            'challenge_token' => $this->twoFactorChallengeToken,
            'code' => $this->twoFactorCode,
        ]);

        if (! $response['ok']) {
            $this->error = $response['message'] ?? 'Code did not verify.';
            $this->verifying2fa = false;
            return;
        }

        $this->flash = 'Two-factor authentication enabled. You will receive an email code each time you sign in, and you can now add passkeys.';
        $this->verifying2fa = false;
        $this->close2fa();
        $this->load();
    }

    public function disable2fa(): void
    {
        $this->error = null;

        if (! $this->disablePassword) {
            $this->error = 'Enter your password to disable 2FA.';
            return;
        }

        $response = Api::post('/security/2fa/disable', ['password' => $this->disablePassword]);

        if (! $response['ok']) {
            $this->error = $response['message'] ?? 'Disable failed.';
            return;
        }

        $this->flash = 'Two-factor authentication disabled. Passkey sign-in is paused until you re-enable 2FA.';
        $this->close2fa();
        $this->load();
    }

    public function openPasskey(): void
    {
        $this->error = null;

        if (! (auth()->user()?->two_factor_enabled)) {
            $this->error = 'Enable two-factor authentication (Email OTP) first before adding a passkey.';
            return;
        }

        $this->passkeyName = '';
        $this->passkeyPassword = '';
        $this->passkeyStep = 'confirm';
        $this->showPasskey = true;
    }

    public function closePasskey(): void
    {
        session()->forget('auth.password_confirmed_at');

        $this->showPasskey = false;
        $this->passkeyStep = 'confirm';
        $this->passkeyName = '';
        $this->passkeyPassword = '';
    }

    public function confirmPasskeyPassword(): void
    {
        $this->error = null;

        $user = Auth::user();

        if (! $user || ! $user->two_factor_enabled) {
            $this->error = 'Enable two-factor authentication (Email OTP) first.';
            $this->closePasskey();
            return;
        }

        $this->passkeyName = trim($this->passkeyName);

        if ($this->passkeyName === '' || mb_strlen($this->passkeyName) > 100) {
            $this->error = 'Enter a passkey name of up to 100 characters.';
            return;
        }

        if ($this->passkeyPassword === '') {
            $this->error = 'Enter your password to continue.';
            return;
        }

        if (! Hash::check($this->passkeyPassword, $user->password)) {
            $this->error = 'Password is incorrect.';
            $this->passkeyPassword = '';
            return;
        }

        $this->passkeyPassword = '';

        session()->put('auth.password_confirmed_at', time());

        $this->passkeyStep = 'ready';
    }

    public function passkeyRegistered(): void
    {
        $this->closePasskey();

        $this->flash = 'Passkey added. You can now sign in with your phone.';
        $this->load();
    }

    public function passkeyFailed(string $message): void
    {
        $this->flash = null;
        $this->error = Str::limit(strip_tags($message), 200);
    }

    public function strengthPercent(): int
    {
        return max(0, min(100, ((int) ($this->passwordInfo['strength'] ?? 3)) * 20));
    }

    public function openRenamePasskey(int $id): void
    {
        $row = collect($this->passkeys)->firstWhere('id', $id);
        if (! $row) {
            $this->error = 'Passkey not found.';
            return;
        }

        $this->error = null;
        $this->renamePasskeyId = $id;
        $this->renamePasskeyName = $row['name'] ?? '';
        $this->showRenamePasskey = true;
    }

    public function closeRenamePasskey(): void
    {
        $this->showRenamePasskey = false;
        $this->renamePasskeyId = null;
        $this->renamePasskeyName = '';
    }

    public function submitRenamePasskey(): void
    {
        $this->error = null;
        $name = trim($this->renamePasskeyName);

        if ($name === '' || mb_strlen($name) > 100) {
            $this->error = 'Enter a passkey name of up to 100 characters.';
            return;
        }

        $response = Api::put('/security/passkeys/' . $this->renamePasskeyId, [
            'name' => $name,
        ]);

        if (! $response['ok']) {
            $this->error = $response['message'] ?? 'Unable to rename passkey.';
            return;
        }

        $this->flash = 'Passkey renamed.';
        $this->closeRenamePasskey();
        $this->load();
    }

    public function openDeletePasskey(int $id): void
    {
        $row = collect($this->passkeys)->firstWhere('id', $id);
        if (! $row) {
            $this->error = 'Passkey not found.';
            return;
        }

        $this->error = null;
        $this->deletePasskeyId = $id;
        $this->deletePasskeyLabel = $row['name'] ?? 'Passkey';
        $this->deletePasskeyPassword = '';
        $this->showDeletePasskey = true;
    }

    public function closeDeletePasskey(): void
    {
        $this->showDeletePasskey = false;
        $this->deletePasskeyId = null;
        $this->deletePasskeyLabel = '';
        $this->deletePasskeyPassword = '';
    }

    public function submitDeletePasskey(): void
    {
        $this->error = null;

        if ($this->deletePasskeyPassword === '') {
            $this->error = 'Enter your password to remove this passkey.';
            return;
        }

        $response = Api::delete('/security/passkeys/' . $this->deletePasskeyId, [
            'password' => $this->deletePasskeyPassword,
        ]);

        if (! $response['ok']) {
            $this->error = $response['message'] ?? 'Unable to remove passkey.';
            $this->deletePasskeyPassword = '';
            return;
        }

        $this->flash = 'Passkey removed. It can no longer be used to sign in.';
        $this->closeDeletePasskey();
        $this->load();
    }

    public function render()
    {
        $view = view('livewire.employee.security');

        if ($this->embedded) {
            return $view;
        }

        return $view->layout('layouts.portal', ['title' => 'Security', 'breadcrumb' => 'Security']);
    }
}