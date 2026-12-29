/**
 * brendonpietro/laravel-admin-panel — browser side.
 *
 * Import it from the app's Vite entry (e.g. resources/js/admin.js):
 *
 *     import '../../vendor/brendonpietro/laravel-admin-panel/resources/js/admin-panel.js';
 *
 * Alpine comes with Livewire, which the panel layout always loads. Dashboard
 * charts need Chart.js in the app (npm install chart.js); it is imported only
 * on pages that have a chart (see charts.js).
 *
 * Public API (window.AdminPanel):
 *     AdminPanel.toast('Saved')                          // info
 *     AdminPanel.toast.success('Saved', { title, duration })
 *     AdminPanel.confirm({ message, variant: 'danger' }).then((ok) => …)
 *     AdminPanel.openModal('name') / AdminPanel.closeModal('name')
 *     AdminPanel.masks.plate = 'aaa-9*99'               // custom mask, then <x-admin-panel::input mask="plate">
 *
 * Failed Livewire requests: a dashboard widget that fails to load shows its
 * error state (with "Try again"); an expired session (HTTP 419) opens the
 * panel's notice (modal "admin-panel-session-expired") instead of Livewire's
 * native confirm. See widgets.js.
 *
 * With admin-panel.navigate on, the panel changes screens without reloading the
 * page (see navigate.js): register Alpine components and listeners once, not per
 * page load.
 *
 * Browser events (also what Livewire's $this->dispatch() sends):
 *     toast           { type, message, title?, duration? }
 *     confirm-action  { title?, message?, confirmText?, cancelText?, variant?, livewire?: { id, method, params } }
 *     open-modal      'name' or { name }
 *     close-modal     'name' or { name }
 */

import { mask, masks, registerFormComponents, registerInputNormalizers, registerLivewireErrorFocus } from './forms.js';
import { navigateRedirects, navigateSettings, registerNavigation } from './navigate.js';
import { createSessionKeeper, sessionSettings } from './session.js';
import { focusContent, lockScroll, registerNavGroups, shell } from './shell.js';
import { watchTable } from './table-fit.js';
import { registerTheme, THEME_CHANGED } from './theme.js';
import { registerLivewireErrorHandling, releaseAfterFailure, retryWidget } from './widgets.js';

const TOAST_TYPES = ['success', 'error', 'warning', 'info'];

let toastSequence = 0;

function dispatch(name, detail) {
    window.dispatchEvent(new CustomEvent(name, { detail }));
}

// Event details may be a string, an object, or (from Livewire) an array holding either.
function normalizeDetail(detail) {
    if (Array.isArray(detail)) {
        detail = detail[0];
    }

    return detail ?? {};
}

function modalName(detail) {
    detail = normalizeDetail(detail);

    return typeof detail === 'string' ? detail : detail.name;
}

// Public API ------------------------------------------------------------------

function toast(message, options = {}) {
    if (typeof message === 'object' && message !== null) {
        options = message;
        message = options.message;
    }

    dispatch('toast', { type: 'info', ...options, message });
}

TOAST_TYPES.forEach((type) => {
    toast[type] = (message, options = {}) => toast(message, { ...options, type });
});

function confirm(options = {}) {
    if (typeof options === 'string') {
        options = { message: options };
    }

    return new Promise((resolve) => dispatch('confirm-action', { ...options, resolve }));
}

const api = {
    toast,
    confirm,
    openModal: (name) => dispatch('open-modal', { name }),
    closeModal: (name) => dispatch('close-modal', { name }),
    // Input masks: AdminPanel.masks.plate = 'aaa-9*99';
    masks,
    mask,
};

window.AdminPanel = Object.assign(window.AdminPanel || {}, api);

// Phone prefixes (+55, 0) and upper-case codes, before the masks format them.
registerInputNormalizers(document);

// Frame and theme ---------------------------------------------------------------

registerTheme(window);
registerNavGroups(window);

// Keeps the open page signed in. Set up before Livewire sends anything.
const session = sessionSettings(document);
const keeper = session
    ? createSessionKeeper(window, session, {
        onEnded: () => api.openModal('admin-panel-session-expired'),
        onRestored: () => {
            api.closeModal('admin-panel-session-expired');
            toast.success(document.querySelector('[data-ap-session-restored]')?.dataset.apSessionRestored);
        },
    })
    : null;

keeper?.start();

// Screens changing without a reload (admin-panel.navigate).
const navigation = navigateSettings(document);

if (navigation) {
    registerNavigation(window, navigation);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => focusContent(window));
} else {
    focusContent(window);
}

// Alpine components -----------------------------------------------------------

// Dashboard charts: Chart.js is loaded (a separate chunk) the first time a page has one.
function registerChartComponent(Alpine) {
    Alpine.data('apChart', (payload) => {
        // Kept out of Alpine's reactive data: a proxied Chart instance breaks Chart.js.
        let chart = null;
        let destroyed = false;
        let onTheme = null;

        return {
            async init() {
                const { renderChart } = await import('./charts.js');

                // Removed (filter changed, page left) while Chart.js was loading.
                if (destroyed || !this.$refs.canvas?.isConnected) {
                    return;
                }

                chart = renderChart(this.$refs.canvas, payload);
                // New colors at once when the theme changes.
                onTheme = () => {
                    chart = renderChart(this.$refs.canvas, payload, { animate: false });
                };
                window.addEventListener(THEME_CHANGED, onTheme);
            },

            destroy() {
                destroyed = true;
                window.removeEventListener(THEME_CHANGED, onTheme);
                chart?.destroy();
                chart = null;
            },
        };
    });
}

function registerComponents(Alpine) {
    registerFormComponents(Alpine);
    registerChartComponent(Alpine);

    Alpine.data('apShell', () => shell(window));

    Alpine.directive('ap-scroll-lock', (element, { expression }, { effect, evaluateLater, cleanup }) => {
        const evaluate = evaluateLater(expression);

        effect(() => evaluate((open) => lockScroll(document.documentElement, element, Boolean(open))));
        cleanup(() => lockScroll(document.documentElement, element, false));
    });

    Alpine.directive('ap-fit-table', (element, bindings, { cleanup }) => {
        cleanup(watchTable(element, window));
    });

    Alpine.data('apModal', (name, open = false, closeable = true) => ({
        name,
        isOpen: open,
        closeable,

        handleOpen(event) {
            if (modalName(event.detail) === this.name) {
                this.show();
            }
        },

        handleClose(event) {
            if (modalName(event.detail) === this.name) {
                this.close(true);
            }
        },

        show() {
            this.isOpen = true;
        },

        close(force = false) {
            if (this.closeable || force) {
                this.isOpen = false;
            }
        },
    }));

    Alpine.data('apConfirm', (defaults) => ({
        defaults,
        isOpen: false,
        request: null,
        title: '',
        message: '',
        confirmText: '',
        cancelText: '',
        variant: 'primary',

        ask(detail) {
            detail = normalizeDetail(detail);

            if (typeof detail === 'string') {
                detail = { message: detail };
            }

            // A new request replaces one still waiting for an answer.
            this.request?.resolve?.(false);

            const danger = detail.variant === 'danger';

            this.request = detail;
            this.variant = danger ? 'danger' : 'primary';
            this.title = detail.title || (danger ? this.defaults.dangerTitle : this.defaults.title);
            this.message = detail.message || (danger ? this.defaults.dangerMessage : this.defaults.message);
            this.confirmText = detail.confirmText || (danger ? this.defaults.dangerConfirmText : this.defaults.confirmText);
            this.cancelText = detail.cancelText || this.defaults.cancelText;
            this.isOpen = true;
        },

        accept() {
            const request = this.request;

            this.finish(true);

            if (request?.livewire && window.Livewire) {
                const { id, method, params = [] } = request.livewire;

                window.Livewire.find(id)?.call(method, ...params);
            }
        },

        cancel() {
            this.finish(false);
        },

        finish(answer) {
            const request = this.request;

            this.request = null;
            this.isOpen = false;

            request?.resolve?.(answer);
        },
    }));

    Alpine.data('apToasts', (initial = [], durations = {}, limit = 5) => ({
        toasts: [],
        durations,
        limit,
        timers: {},

        init() {
            initial.forEach((item) => this.add(item));
        },

        add(detail) {
            detail = normalizeDetail(detail);

            if (typeof detail === 'string') {
                detail = { message: detail };
            }

            if (!detail.message) {
                return;
            }

            const type = TOAST_TYPES.includes(detail.type) ? detail.type : 'info';
            const duration = detail.duration !== undefined ? detail.duration : this.durations[type];
            const item = { id: ++toastSequence, type, title: detail.title || null, message: detail.message, duration, remaining: duration };

            this.toasts.push(item);

            // Keep the stack short: drop the oldest toasts that would close by themselves anyway.
            while (this.toasts.length > this.limit) {
                const oldest = this.toasts.find((toast) => toast.duration) ?? this.toasts[0];

                this.dismiss(oldest.id);
            }

            this.start(item);
        },

        start(item) {
            if (!item.duration) {
                return;
            }

            item.startedAt = Date.now();
            this.timers[item.id] = setTimeout(() => this.dismiss(item.id), item.remaining);
        },

        pause(item) {
            if (!this.timers[item.id]) {
                return;
            }

            clearTimeout(this.timers[item.id]);
            delete this.timers[item.id];
            item.remaining = Math.max(1000, item.remaining - (Date.now() - item.startedAt));
        },

        resume(item) {
            if (item.duration && !this.timers[item.id]) {
                this.start(item);
            }
        },

        dismiss(id) {
            clearTimeout(this.timers[id]);
            delete this.timers[id];
            this.toasts = this.toasts.filter((toast) => toast.id !== id);
        },
    }));
}

if (window.Alpine) {
    registerComponents(window.Alpine);
} else {
    document.addEventListener('alpine:init', () => registerComponents(window.Alpine));
}

// Failed Livewire requests ------------------------------------------------------

function registerErrorHandling(Livewire) {
    registerLivewireErrorHandling(Livewire, {
        onExpired: () => api.openModal('admin-panel-session-expired'),
        report: (message) => console.error(message),
    });
    registerLivewireErrorFocus(Livewire);
    releaseAfterFailure(document, Livewire);

    if (navigation) {
        navigateRedirects(window, Livewire, navigation);
    }
}

if (window.Livewire) {
    registerErrorHandling(window.Livewire);
} else {
    document.addEventListener('livewire:init', () => registerErrorHandling(window.Livewire));
}

document.addEventListener('click', (event) => {
    const button = event.target.closest?.('[data-ap-widget-retry]');

    if (button) {
        retryWidget(button.closest('.ap-widget'), (element, expression) => window.Alpine.evaluate(element, expression));
    }
});

// data-confirm ----------------------------------------------------------------
//
// <button data-confirm="Delete this order?" data-confirm-variant="danger" wire:click="delete(5)">
// <form method="POST" data-confirm="Send the invoice?">
//
// The original action (Livewire call, form submit, link) only runs after the
// user confirms. Optional: data-confirm-title, data-confirm-button, data-confirm-cancel.

const confirmed = new WeakSet();

function confirmOptions(element) {
    const data = element.dataset;

    return {
        message: data.confirm || undefined,
        title: data.confirmTitle,
        confirmText: data.confirmButton,
        cancelText: data.confirmCancel,
        variant: data.confirmVariant,
    };
}

document.addEventListener(
    'click',
    (event) => {
        const element = event.target.closest('[data-confirm]');

        if (!element || element.tagName === 'FORM' || element.matches(':disabled')) {
            return;
        }

        if (confirmed.has(element)) {
            confirmed.delete(element);

            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();

        confirm(confirmOptions(element)).then((ok) => {
            if (ok) {
                confirmed.add(element);
                element.click();
            }
        });
    },
    true,
);

document.addEventListener(
    'submit',
    (event) => {
        const form = event.target;

        if (!(form instanceof HTMLFormElement) || !form.matches('[data-confirm]')) {
            return;
        }

        if (confirmed.delete(form) || keeper?.resubmitting(form)) {
            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();

        const submitter = event.submitter;

        confirm(confirmOptions(form)).then((ok) => {
            if (ok) {
                confirmed.add(form);
                form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
            }
        });
    },
    true,
);

export default window.AdminPanel;
