@props(['title' => null, 'breadcrumb' => null])

@php
    $user = auth()->user();
    $needs2fa = $user && ! $user->two_factor_enabled && ! session()->has('impersonated_by_user_id');
    $onSecurityPage = request()->routeIs('portal.employee.security', 'portal.security');
    $promptNow = (bool) session('nks_prompt_2fa', false);
@endphp

<div class="nks-app {{ session()->has('impersonated_by_user_id') ? 'is-impersonating' : '' }}"
     x-data="nksShell()"
     x-init="init()">

    @include('components.nks.impersonation-banner')

    <x-nks.sidebar :user="$user" />

    <div class="nks-main">
        <x-nks.topbar :user="$user" :title="$title" :breadcrumb="$breadcrumb" />

        @if ($needs2fa && ! $onSecurityPage)
            <div class="nks-2fa-banner" role="alert">
                <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
                <div class="nks-2fa-banner-body">
                    <strong>Action required: Enable Two-Factor Authentication (Email OTP)</strong>
                    <span>Add an extra layer of security to prevent unauthorized access and password guessing. Passkeys and QR sign-in are locked until 2FA is enabled.</span>
                </div>
                <a href="{{ route('portal.employee.security', ['setup' => '2fa']) }}"
                   wire:navigate
                   class="nks-btn nks-btn--primary nks-btn--sm">
                    <i class="fa-solid fa-lock" aria-hidden="true"></i>
                    Enable 2FA
                </a>
            </div>
        @endif

        <main id="main-content" class="nks-content" role="main">
            {{ $slot }}
        </main>
    </div>

    @if ($needs2fa && ! $onSecurityPage)
        <div x-data="{
                open: false,
                init() {
                    const force = {{ $promptNow ? 'true' : 'false' }};
                    if (force) {
                        sessionStorage.removeItem('nks-2fa-snooze-until');
                        this.open = true;
                        return;
                    }
                    const until = Number(sessionStorage.getItem('nks-2fa-snooze-until') || 0);
                    if (!until || Date.now() > until) {
                        this.open = true;
                    }
                },
                snooze() {
                    sessionStorage.setItem('nks-2fa-snooze-until', String(Date.now() + 5 * 60 * 1000));
                    this.open = false;
                }
             }"
             x-show="open"
             x-cloak
             class="nks-modal-backdrop"
             @keydown.escape.window="snooze()">
            <div class="nks-modal nks-modal--sm" role="dialog" aria-modal="true" aria-labelledby="nks-2fa-modal-title" x-trap>
                <header class="nks-modal-head">
                    <h3 id="nks-2fa-modal-title">Secure your account with 2FA</h3>
                    <button type="button" @click="snooze()" class="nks-modal-close" aria-label="Remind me later">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </header>
                <div class="nks-modal-body">
                    <div class="nks-notice nks-notice--warning" style="margin-bottom: 14px;">
                        <i class="fa-solid fa-shield-halved" aria-hidden="true"></i>
                        <div class="nks-notice-body">
                            Your account currently uses only a password.
                        </div>
                    </div>
                    <p style="font-size: 13px; color: var(--nks-body); line-height: 1.55; margin-bottom: 10px;">
                        Enable <strong>Two-Factor Authentication (Email OTP)</strong> so each sign-in sends a one-time 6-digit code to your email. This protects your account against unauthorized access and password guessing.
                    </p>
                    <p style="font-size: 12px; color: var(--nks-muted); line-height: 1.5; margin: 0;">
                        Once 2FA is enabled, you can also add passkeys for QR code sign-in.
                    </p>
                </div>
                <footer class="nks-modal-foot">
                    <button type="button" @click="snooze()" class="nks-btn nks-btn--outline">
                        Remind me later
                    </button>
                    <a href="{{ route('portal.employee.security', ['setup' => '2fa']) }}"
                       wire:navigate
                       class="nks-btn nks-btn--primary">
                        <i class="fa-solid fa-lock" aria-hidden="true"></i>
                        Enable 2FA now
                    </a>
                </footer>
            </div>
        </div>
    @endif

    <div class="nks-mobile-backdrop"
         :class="{ 'is-open': mobileOpen }"
         x-show="mobileOpen"
         x-cloak
         @click="mobileOpen = false"
         aria-hidden="true"></div>
</div>