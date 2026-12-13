import './bootstrap';
import './api';
import './upload-status';
import './approval-signature';
import './title-tooltip';
import { Passkeys, NotSupportedError, UserCancelledError, PasskeyExistsError, ServerError } from '@laravel/passkeys';

import * as bootstrap from 'bootstrap';
window.bootstrap = bootstrap;

// Register Alpine extensions before Livewire boots Alpine.
// Do not import Alpine here, Livewire ships and starts its own.
document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine;

    if (!Alpine) return;

    const passkeyMessage = (error, fallback) => {
        if (error instanceof UserCancelledError) {
            return 'The passkey prompt was cancelled. Try again when you are ready.';
        }

        if (error instanceof NotSupportedError) {
            return 'This browser does not support passkeys.';
        }

        if (error instanceof PasskeyExistsError) {
            return 'This device already has a passkey for your account.';
        }

        if (error instanceof ServerError && error.status === 429) {
            return 'Too many attempts. Wait a minute and try again.';
        }

        return (error && error.message) ? error.message : fallback;
    };

    Alpine.data('nksPasskeyLogin', () => ({
        phase: 'idle',
        supported: true,

        init() {
            this.supported = Passkeys.isSupported();
        },

        get label() {
            if (this.phase === 'waiting') return 'Waiting for your phone...';
            if (this.phase === 'success') return 'Signing in...';
            if (this.phase === 'error') return 'Try again';
            return 'Show QR code';
        },

        get busy() {
            return this.phase === 'waiting' || this.phase === 'success';
        },

        async run() {
            if (this.busy || !this.supported) return;

            this.phase = 'waiting';

            try {
                const response = await Passkeys.verify({ remember: false });

                this.phase = 'success';
                window.location.assign((response && response.redirect) || '/dashboard');
            } catch (error) {
                this.phase = 'error';
                await this.$wire.passkeyFailed(passkeyMessage(error, 'Passkey sign in failed.'));
            }
        },
    }));

    Alpine.data('nksPasskeyRegister', () => ({
        busy: false,

        async run() {
            if (this.busy) return;

            this.busy = true;

            try {
                await Passkeys.register({ name: this.$wire.passkeyName });
                await this.$wire.passkeyRegistered();
            } catch (error) {
                await this.$wire.passkeyFailed(passkeyMessage(error, 'Passkey registration failed.'));
            } finally {
                this.busy = false;
            }
        },
    }));

    Alpine.directive('trap', (el) => {
        const selector = [
            'a[href]',
            'button:not([disabled])',
            'input:not([disabled]):not([type="hidden"])',
            'select:not([disabled])',
            'textarea:not([disabled])',
            '[tabindex]:not([tabindex="-1"])',
        ].join(',');

        const focusables = () =>
            Array.from(el.querySelectorAll(selector))
                .filter((n) => n.offsetParent !== null && n.getAttribute('aria-hidden') !== 'true');

        const previousFocus = document.activeElement;

        const onKeydown = (e) => {
            if (e.key === 'Escape') {
                el.dispatchEvent(new CustomEvent('modal-escape', { bubbles: true }));
                return;
            }

            if (e.key !== 'Tab') return;

            const nodes = focusables();
            if (nodes.length === 0) {
                e.preventDefault();
                return;
            }

            const first = nodes[0];
            const last = nodes[nodes.length - 1];

            if (e.shiftKey && document.activeElement === first) {
                e.preventDefault();
                last.focus();
            } else if (!e.shiftKey && document.activeElement === last) {
                e.preventDefault();
                first.focus();
            }
        };

        const timer = setTimeout(() => {
            const nodes = focusables();
            (nodes.length > 0 ? nodes[0] : el).focus();
        }, 50);

        el.addEventListener('keydown', onKeydown);

        return () => {
            clearTimeout(timer);
            el.removeEventListener('keydown', onKeydown);
            if (previousFocus && typeof previousFocus.focus === 'function') {
                try { previousFocus.focus(); } catch (e) { /* noop */ }
            }
        };
    });
});

// Shell state used by the sidebar and topbar via x-data="nksShell()"
window.nksShell = function () {
    return {
        mobileOpen: false,
        collapsed: false,
        isMobile: false,

        // The icon-only rail is a desktop feature; on phones/tablets the drawer is always full width
        get compact() {
            return this.collapsed && ! this.isMobile;
        },

        init() {
            const stored = localStorage.getItem('nks-sidebar-collapsed');
            this.collapsed = stored === 'true';

            const mq = window.matchMedia('(max-width: 1023px)');
            this.isMobile = mq.matches;
            mq.addEventListener('change', (e) => {
                this.isMobile = e.matches;
                if (! e.matches) this.mobileOpen = false;
            });

            this.$watch('collapsed', (value) => {
                localStorage.setItem('nks-sidebar-collapsed', value ? 'true' : 'false');
            });

            // Close the drawer after navigating or pressing Escape
            document.addEventListener('livewire:navigated', () => { this.mobileOpen = false; });
            document.addEventListener('keydown', (e) => { if (e.key === 'Escape') this.mobileOpen = false; });
        },

        toggleCollapsed() {
            if (this.isMobile) {
                this.mobileOpen = false;
                return;
            }
            this.collapsed = ! this.collapsed;
        },
    };
};

// Theme toggle triggered from the topbar button
window.nksToggleTheme = function () {
    const isDark = document.documentElement.classList.contains('dark');
    const next = isDark ? 'light' : 'dark';

    document.documentElement.classList.toggle('dark', next === 'dark');
    localStorage.setItem('nks-theme', next);

    const icon = document.getElementById('nks-theme-icon');
    if (icon) {
        icon.classList.toggle('fa-moon', next !== 'dark');
        icon.classList.toggle('fa-sun', next === 'dark');
    }
};

// Sync the theme icon on first paint if the user already selected dark
document.addEventListener('DOMContentLoaded', () => {
    const icon = document.getElementById('nks-theme-icon');
    if (icon && document.documentElement.classList.contains('dark')) {
        icon.classList.remove('fa-moon');
        icon.classList.add('fa-sun');
    }
});

// Toast stack
const ICONS = {
    success: 'fa-solid fa-check',
    error: 'fa-solid fa-xmark',
    warning: 'fa-solid fa-triangle-exclamation',
    info: 'fa-solid fa-circle-info',
};

function ensureToastStack() {
    let stack = document.getElementById('nks-toast-stack');
    if (!stack) {
        stack = document.createElement('div');
        stack.id = 'nks-toast-stack';
        stack.className = 'nks-toast-stack';
        stack.setAttribute('role', 'status');
        stack.setAttribute('aria-live', 'polite');
        document.body.appendChild(stack);
    }
    return stack;
}

window.nksToast = function (type, title, message = '', duration = 5200) {
    const stack = ensureToastStack();
    const toast = document.createElement('div');
    toast.className = `nks-toast nks-toast--${type}`;

    const icon = ICONS[type] || ICONS.info;

    toast.innerHTML = `
        <div class="nks-toast-icon"><i class="${icon}" aria-hidden="true"></i></div>
        <div class="nks-toast-body">
            <p class="nks-toast-title"></p>
            ${message ? '<p class="nks-toast-message"></p>' : ''}
        </div>
        <button type="button" class="nks-toast-close" aria-label="Dismiss">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
    `;

    toast.querySelector('.nks-toast-title').textContent = title;
    if (message) toast.querySelector('.nks-toast-message').textContent = message;

    const dismiss = () => {
        toast.classList.add('is-leaving');
        setTimeout(() => toast.remove(), 200);
    };

    toast.querySelector('.nks-toast-close').addEventListener('click', dismiss);
    stack.appendChild(toast);

    if (duration > 0) setTimeout(dismiss, duration);

    return toast;
};

// Accept `window.dispatchEvent(new CustomEvent('toast', { detail: {...} }))`
window.addEventListener('toast', (e) => {
    const { type = 'info', title = '', message = '' } = e.detail || {};
    window.nksToast(type, title, message);
});

// Accept `$this->dispatch('toast', type: ..., title: ..., message: ...)` from Livewire
document.addEventListener('livewire:init', () => {
    Livewire.on('toast', (payload) => {
        const data = Array.isArray(payload) ? payload[0] : payload;
        window.nksToast(data.type || 'info', data.title || '', data.message || '');
    });
});

// A restored portal document must go through the server's session checks.
window.addEventListener('pagehide', (event) => {
    if (event.persisted && document.body.hasAttribute('data-nks-portal')) {
        document.body.hidden = true;
    }
});

window.addEventListener('pageshow', (event) => {
    if (event.persisted && document.body.hasAttribute('data-nks-portal')) {
        document.body.hidden = true;
        window.location.reload();
    }
});

document.addEventListener('livewire:navigate', (event) => {
    const { history, cached, url } = event.detail;
    if (history && cached && url.pathname.startsWith('/portal/')) {
        event.preventDefault();
        window.location.replace(url.href);
    }
});

// Page transition loader
document.addEventListener('livewire:navigating', () => {
    document.getElementById('nks-page-loader')?.classList.add('is-active');
});

document.addEventListener('livewire:navigated', () => {
    document.getElementById('nks-page-loader')?.classList.remove('is-active');
});

document.addEventListener('keydown', (e) => {
    const tag = (document.activeElement?.tagName || '').toLowerCase();
    const isTyping = tag === 'input' || tag === 'textarea' || tag === 'select'
        || document.activeElement?.isContentEditable;

    if (isTyping) return;

    const isSlash = e.key === '/';
    const isCmdK = (e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k';

    if (! isSlash && ! isCmdK) return;

    const searchInput = document.querySelector('.nks-search-input');

    if (! searchInput) return;

    e.preventDefault();
    searchInput.focus();
    searchInput.select?.();
});
