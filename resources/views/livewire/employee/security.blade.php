<div class="page-security" wire:init="load">
    <x-nks.loading-overlay :loading="$loading" targets="load" />
    <x-nks.notice-stack :error="$error" :success="$flash" />

    @if ($loading)
        <div class="panel" style="min-height: 400px;"></div>
    @else
        @php $twoFaOn = (bool) ($passwordInfo['two_factor_enabled'] ?? false); @endphp

        @if (! $twoFaOn)
            <div class="nks-notice nks-notice--warning" role="alert">
                <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
                <div class="nks-notice-body">
                    <strong class="nks-notice-title">Two-factor authentication is disabled</strong>
                    Enable Email OTP below to add a second layer of security against unauthorized access and password guessing. Passkeys can only be used once 2FA is enabled.
                </div>
                <button type="button" wire:click="open2fa" class="nks-btn nks-btn--primary nks-btn--sm">
                    Enable 2FA now
                </button>
            </div>
        @endif

        <div class="sc-layout">
            <div class="sc-left">
                <div class="panel">
                    <h2>Account security</h2>

                    <div class="sc-row">
                        <div class="sc-row-icon"><i class="fa-solid fa-key"></i></div>
                        <div class="sc-row-body">
                            <strong>Change password</strong>
                            <span>Update your password regularly to keep your account safe</span>
                        </div>
                        <button type="button" wire:click="openPassword" class="nks-btn nks-btn--outline nks-btn--sm">
                            Change
                        </button>
                    </div>

                    <div class="sc-row">
                        <div class="sc-row-icon"><i class="fa-solid fa-envelope-circle-check"></i></div>
                        <div class="sc-row-body">
                            <strong>
                                Two-factor authentication (Email OTP)
                                @if ($twoFaOn)
                                    <x-nks.badge tone="success">Enabled</x-nks.badge>
                                @else
                                    <x-nks.badge tone="gold">Not enabled</x-nks.badge>
                                @endif
                            </strong>
                            <span>Receive a 6-digit verification code by email each time you sign in</span>
                        </div>
                        <button type="button" wire:click="open2fa" class="nks-btn {{ $twoFaOn ? 'nks-btn--outline' : 'nks-btn--primary' }} nks-btn--sm">
                            {{ $twoFaOn ? 'Manage' : 'Enable' }}
                        </button>
                    </div>

                    <div class="sc-row">
                        <div class="sc-row-icon"><i class="fa-solid fa-fingerprint"></i></div>
                        <div class="sc-row-body">
                            <strong>
                                Passkeys
                                @if (! $twoFaOn)
                                    <x-nks.badge tone="muted">Requires 2FA</x-nks.badge>
                                @elseif ($passkeyCount > 0)
                                    <x-nks.badge tone="success">{{ $passkeyCount }} enrolled</x-nks.badge>
                                @else
                                    <x-nks.badge tone="muted">Not enrolled</x-nks.badge>
                                @endif
                            </strong>
                            <span>
                                @if (! $twoFaOn)
                                    Enable two-factor authentication (Email OTP) first to add passkeys for QR code or biometric sign-in.
                                @else
                                    Sign in with your phone's biometrics or QR code instead of typing an email code.
                                @endif
                            </span>
                        </div>
                        <button type="button"
                                wire:click="openPasskey"
                                class="nks-btn nks-btn--outline nks-btn--sm"
                                @disabled(! $twoFaOn)>
                            Add passkey
                        </button>
                    </div>

                    <div class="sc-row">
                        <div class="sc-row-icon"><i class="fa-solid fa-desktop"></i></div>
                        <div class="sc-row-body">
                            <strong>Active sessions</strong>
                            <span>{{ count($sessions) }} active {{ \Illuminate\Support\Str::plural('session', count($sessions)) }}</span>
                        </div>
                        <button type="button" wire:click="$refresh" class="nks-btn nks-btn--outline nks-btn--sm">
                            Refresh
                        </button>
                    </div>
                </div>

                <div class="panel">
                    <div class="sc-panel-head">
                        <h2>Registered passkeys</h2>
                        @if ($twoFaOn)
                            <button type="button" wire:click="openPasskey" class="nks-btn nks-btn--outline nks-btn--sm">
                                <i class="fa-solid fa-plus"></i>
                                Add passkey
                            </button>
                        @endif
                    </div>

                    @if (count($passkeys) === 0)
                        <div class="nks-card-empty">
                            <i class="fa-solid fa-fingerprint"></i>
                            <p>
                                @if ($twoFaOn)
                                    No passkeys registered yet. Add one to sign in faster with your phone or device biometrics.
                                @else
                                    No passkeys registered. Enable Email OTP 2FA above to add a passkey.
                                @endif
                            </p>
                        </div>
                    @else
                        @if (! $twoFaOn)
                            <div class="nks-notice nks-notice--warning" style="margin-bottom: 12px;">
                                <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                                <div class="nks-notice-body">
                                    Your passkeys are paused because 2FA is disabled. Re-enable Email OTP to use them, or remove unused ones below.
                                </div>
                            </div>
                        @endif

                        @foreach ($passkeys as $pk)
                            <div class="sc-row" wire:key="pk-{{ $pk['id'] }}">
                                <div class="sc-row-icon"><i class="fa-solid fa-fingerprint"></i></div>
                                <div class="sc-row-body">
                                    <strong>
                                        {{ $pk['name'] ?? 'Passkey' }}
                                        @if ($twoFaOn)
                                            <x-nks.badge tone="success">Active</x-nks.badge>
                                        @else
                                            <x-nks.badge tone="muted">Paused</x-nks.badge>
                                        @endif
                                    </strong>
                                    <span>
                                        Added {{ ! empty($pk['created_at']) ? \Carbon\Carbon::parse($pk['created_at'])->format('d M Y') : '-' }}
                                        &middot;
                                        Last used {{ ! empty($pk['last_used_at']) ? \Carbon\Carbon::parse($pk['last_used_at'])->diffForHumans() : 'never' }}
                                    </span>
                                </div>
                                <div class="sc-row-actions">
                                    <button type="button"
                                            wire:click="openRenamePasskey({{ $pk['id'] }})"
                                            class="nks-btn nks-btn--outline nks-btn--sm"
                                            title="Rename passkey">
                                        <i class="fa-solid fa-pen"></i>
                                        Rename
                                    </button>
                                    <button type="button"
                                            wire:click="openDeletePasskey({{ $pk['id'] }})"
                                            class="nks-btn nks-btn--danger nks-btn--sm"
                                            title="Remove passkey">
                                        <i class="fa-solid fa-trash-can"></i>
                                        Remove
                                    </button>
                                </div>
                            </div>
                        @endforeach
                    @endif
                </div>

                <div class="panel">
                    <h2>Recent activity</h2>

                    @if (count($activity) === 0)
                        <div class="nks-card-empty">
                            <i class="fa-solid fa-clock-rotate-left"></i>
                            <p>No recent security activity.</p>
                        </div>
                    @else
                        <div class="nks-table-wrapper">
                            <table class="nks-table">
                                <thead>
                                    <tr>
                                        <th>Action</th>
                                        <th>IP address</th>
                                        <th>Time</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($activity as $log)
                                        <tr>
                                            <td>{{ $log['action'] }}</td>
                                            <td><span style="font-family: 'Roboto Mono', monospace; font-size: 11px;">{{ $log['ip_address'] ?? '-' }}</span></td>
                                            <td>{{ isset($log['timestamp']) ? \Carbon\Carbon::parse($log['timestamp'])->format('d M Y H:i') : '-' }}</td>
                                            <td>
                                                <x-nks.badge :tone="$log['log_type'] === 'error' ? 'red' : ($log['log_type'] === 'warning' ? 'gold' : 'success')">
                                                    {{ ucfirst($log['log_type'] ?? 'info') }}
                                                </x-nks.badge>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>

            <div class="sc-right">
                <div class="panel">
                    <h2>Password strength</h2>

                    <div class="sc-strength">
                        <div class="sc-strength-head">
                            <strong>{{ $passwordInfo['strength_label'] ?? 'Unknown' }}</strong>
                            <span>{{ $this->strengthPercent() }}%</span>
                        </div>
                        <div class="sc-strength-bar">
                            <div class="sc-strength-fill sc-strength-fill--{{ ($passwordInfo['strength'] ?? 3) >= 4 ? 'success' : (($passwordInfo['strength'] ?? 3) >= 3 ? 'warning' : 'danger') }}"
                                 style="width: {{ $this->strengthPercent() }}%"></div>
                        </div>
                        <p class="sc-strength-hint">
                            Last changed
                            {{ ! empty($passwordInfo['last_changed_fmt']) ? $passwordInfo['last_changed_fmt'] : '-' }}
                            @if (! empty($passwordInfo['days_since']))
                                ({{ (int) $passwordInfo['days_since'] }} days ago)
                            @endif
                        </p>
                    </div>

                    <div class="sc-tips">
                        <strong>Security tips</strong>
                        <ul>
                            <li><i class="fa-solid fa-circle-check"></i> Use a unique password for this account</li>
                            <li><i class="fa-solid fa-circle-check"></i> Enable Email OTP 2FA for extra security</li>
                            <li><i class="fa-solid fa-circle-check"></i> Add a passkey after enabling 2FA</li>
                            <li><i class="fa-solid fa-circle-check"></i> Report any suspicious activity</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if ($showPassword)
        <div class="nks-modal-backdrop" wire:click.self="closePassword" @keydown.escape.window="$wire.closePassword()">
            <div class="nks-modal nks-modal--md" role="dialog" aria-modal="true" x-trap>
                <header class="nks-modal-head">
                    <h3>Change password</h3>
                    <button type="button" wire:click="closePassword" class="nks-modal-close">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>
                <div class="nks-modal-body">
                    <div class="nks-field">
                        <label class="nks-label">Current password</label>
                        <input type="password" wire:model="currentPassword" class="nks-input" autocomplete="current-password">
                    </div>
                    <div class="nks-field">
                        <label class="nks-label">New password</label>
                        <input type="password" wire:model="newPassword" class="nks-input" autocomplete="new-password">
                        <span class="nks-help">Minimum 8 characters</span>
                    </div>
                    <div class="nks-field">
                        <label class="nks-label">Confirm new password</label>
                        <input type="password" wire:model="newPasswordConfirm" class="nks-input" autocomplete="new-password">
                    </div>
                </div>
                <footer class="nks-modal-foot">
                    <button type="button" wire:click="closePassword" class="nks-btn nks-btn--outline">Cancel</button>
                    <button type="button" wire:click="submitPassword" class="nks-btn nks-btn--primary"
                            wire:loading.attr="disabled" wire:target="submitPassword">
                        <i class="fa-solid fa-check" wire:loading.remove wire:target="submitPassword"></i>
                        <span class="nks-btn-spinner" wire:loading wire:target="submitPassword"></span>
                        Change password
                    </button>
                </footer>
            </div>
        </div>
    @endif

    @if ($show2fa)
        <div class="nks-modal-backdrop" wire:click.self="close2fa" @keydown.escape.window="$wire.close2fa()">
            <div class="nks-modal nks-modal--md" role="dialog" aria-modal="true" x-trap>
                <header class="nks-modal-head">
                    <h3>Two-factor authentication (Email OTP)</h3>
                    <button type="button" wire:click="close2fa" class="nks-modal-close">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>
                <div class="nks-modal-body">
                    @if ($passwordInfo['two_factor_enabled'] ?? false)
                        <p style="margin-bottom: 12px;">
                            Email OTP two-factor authentication is active. Each time you sign in, a 6-digit code will be sent to <strong>{{ auth()->user()->email }}</strong>.
                        </p>
                        @if ($passkeyCount > 0)
                            <div class="nks-notice nks-notice--warning" style="margin-bottom: 14px;">
                                <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                                <div class="nks-notice-body">
                                    Disabling 2FA will also pause your {{ $passkeyCount }} {{ \Illuminate\Support\Str::plural('passkey', $passkeyCount) }} and QR code sign-in until you re-enable 2FA.
                                </div>
                            </div>
                        @endif
                        <div class="nks-field" style="margin-bottom: 14px;">
                            <label class="nks-label">Password</label>
                            <input type="password" wire:model="disablePassword" class="nks-input" autocomplete="current-password">
                        </div>
                        <button type="button" wire:click="disable2fa" class="nks-btn nks-btn--danger nks-btn--block"
                                wire:loading.attr="disabled" wire:target="disable2fa">
                            <i class="fa-solid fa-power-off" wire:loading.remove wire:target="disable2fa"></i>
                            <span class="nks-btn-spinner" wire:loading wire:target="disable2fa"></span>
                            Disable two-factor
                        </button>
                    @else
                        @if ($enabling2fa)
                            <x-nks.spinner label="Sending verification code to your email..." />
                        @else
                            <p style="margin-bottom: 14px;">
                                We sent a 6-digit verification code to <strong>{{ $twoFactorSentTo ?: auth()->user()->email }}</strong>.
                                Enter it below to turn on Email OTP protection for every sign-in.
                            </p>
                            <div class="nks-field" style="margin-bottom: 14px;">
                                <label class="nks-label">6-digit email code</label>
                                <input type="text" wire:model="twoFactorCode" class="nks-input"
                                       maxlength="6" inputmode="numeric" autocomplete="one-time-code" placeholder="000000" autofocus>
                            </div>
                            <button type="button" wire:click="verify2fa" class="nks-btn nks-btn--primary nks-btn--block"
                                    wire:loading.attr="disabled" wire:target="verify2fa">
                                <i class="fa-solid fa-check" wire:loading.remove wire:target="verify2fa"></i>
                                <span class="nks-btn-spinner" wire:loading wire:target="verify2fa"></span>
                                Verify and enable 2FA
                            </button>
                            <div style="margin-top: 12px; text-align: center;">
                                <button type="button" wire:click="resend2faCode"
                                        wire:loading.attr="disabled" wire:target="resend2faCode"
                                        class="nks-btn nks-btn--ghost nks-btn--sm">
                                    Resend verification code
                                </button>
                            </div>
                        @endif
                    @endif
                </div>
                <footer class="nks-modal-foot">
                    <button type="button" wire:click="close2fa" class="nks-btn nks-btn--outline">Close</button>
                </footer>
            </div>
        </div>
    @endif

    @if ($showPasskey)
        <div class="nks-modal-backdrop" wire:click.self="closePasskey" @keydown.escape.window="$wire.closePasskey()">
            <div class="nks-modal nks-modal--md" role="dialog" aria-modal="true" x-trap x-data="nksPasskeyRegister">
                <header class="nks-modal-head">
                    <h3>Add a passkey</h3>
                    <button type="button" wire:click="closePasskey" class="nks-modal-close">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>
                <div class="nks-modal-body">
                    @if ($passkeyStep === 'confirm')
                        <p>Confirm your password, then your browser will ask you to create a passkey on this device or on your phone.</p>

                        <div class="nks-field">
                            <label class="nks-label" for="passkey-name">Passkey name</label>
                            <input id="passkey-name" type="text" wire:model="passkeyName" class="nks-input" maxlength="100" placeholder="My phone">
                        </div>

                        <div class="nks-field">
                            <label class="nks-label" for="passkey-password">Password</label>
                            <input id="passkey-password" type="password" wire:model="passkeyPassword" class="nks-input" autocomplete="current-password">
                        </div>

                        <button type="button" wire:click="confirmPasskeyPassword" class="nks-btn nks-btn--primary nks-btn--block"
                                wire:loading.attr="disabled" wire:target="confirmPasskeyPassword">
                            <span class="nks-btn-spinner" wire:loading wire:target="confirmPasskeyPassword"></span>
                            <i class="fa-solid fa-lock" wire:loading.remove wire:target="confirmPasskeyPassword"></i>
                            Confirm password
                        </button>
                    @else
                        <p>Password confirmed. Choose <strong>Create passkey</strong>, then pick this device or scan the QR code with your phone and confirm with your fingerprint or face.</p>

                        <button type="button" @click="run()" :disabled="busy" class="nks-btn nks-btn--primary nks-btn--block">
                            <span class="nks-btn-spinner" x-show="busy" x-cloak></span>
                            <i class="fa-solid fa-fingerprint" x-show="!busy"></i>
                            Create passkey
                        </button>
                    @endif
                </div>
                <footer class="nks-modal-foot">
                    <button type="button" wire:click="closePasskey" class="nks-btn nks-btn--outline">Close</button>
                </footer>
            </div>
        </div>
    @endif

    @if ($showRenamePasskey)
        <div class="nks-modal-backdrop" wire:click.self="closeRenamePasskey" @keydown.escape.window="$wire.closeRenamePasskey()">
            <div class="nks-modal nks-modal--sm" role="dialog" aria-modal="true" x-trap>
                <header class="nks-modal-head">
                    <h3>Rename passkey</h3>
                    <button type="button" wire:click="closeRenamePasskey" class="nks-modal-close">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>
                <div class="nks-modal-body">
                    <div class="nks-field">
                        <label class="nks-label" for="rename-passkey-name">Passkey name <span class="nks-required">*</span></label>
                        <input id="rename-passkey-name" type="text" wire:model="renamePasskeyName" class="nks-input" maxlength="100" autofocus>
                    </div>
                </div>
                <footer class="nks-modal-foot">
                    <button type="button" wire:click="closeRenamePasskey" class="nks-btn nks-btn--outline">Cancel</button>
                    <button type="button" wire:click="submitRenamePasskey" class="nks-btn nks-btn--primary"
                            wire:loading.attr="disabled" wire:target="submitRenamePasskey">
                        <i class="fa-solid fa-check" wire:loading.remove wire:target="submitRenamePasskey"></i>
                        <span class="nks-btn-spinner" wire:loading wire:target="submitRenamePasskey"></span>
                        Save
                    </button>
                </footer>
            </div>
        </div>
    @endif

    @if ($showDeletePasskey)
        <div class="nks-modal-backdrop" wire:click.self="closeDeletePasskey" @keydown.escape.window="$wire.closeDeletePasskey()">
            <div class="nks-modal nks-modal--sm" role="dialog" aria-modal="true" x-trap>
                <header class="nks-modal-head">
                    <h3>Remove passkey</h3>
                    <button type="button" wire:click="closeDeletePasskey" class="nks-modal-close">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>
                <div class="nks-modal-body">
                    <p style="font-size: 13px; margin-bottom: 14px;">
                        Remove <strong>{{ $deletePasskeyLabel }}</strong>? It will immediately stop working for sign-in on this account.
                    </p>
                    <div class="nks-field">
                        <label class="nks-label" for="delete-passkey-password">Your password <span class="nks-required">*</span></label>
                        <input id="delete-passkey-password" type="password" wire:model="deletePasskeyPassword"
                               class="nks-input" autocomplete="current-password" autofocus>
                    </div>
                </div>
                <footer class="nks-modal-foot">
                    <button type="button" wire:click="closeDeletePasskey" class="nks-btn nks-btn--outline">Cancel</button>
                    <button type="button" wire:click="submitDeletePasskey" class="nks-btn nks-btn--danger"
                            wire:loading.attr="disabled" wire:target="submitDeletePasskey">
                        <i class="fa-solid fa-trash-can" wire:loading.remove wire:target="submitDeletePasskey"></i>
                        <span class="nks-btn-spinner" wire:loading wire:target="submitDeletePasskey"></span>
                        Remove passkey
                    </button>
                </footer>
            </div>
        </div>
    @endif
</div>