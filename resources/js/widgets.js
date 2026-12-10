/**
 * Failed Livewire requests in the panel.
 *
 * - A lazy dashboard widget whose loading request fails (419, 404, 500, network)
 *   swaps its skeleton for the error state its placeholder carries (a
 *   <template data-ap-widget-failed>), instead of staying a skeleton; its
 *   "Try again" button repeats the lazy load.
 * - An expired session or CSRF token (HTTP 419) opens the panel's own notice
 *   (onExpired) instead of Livewire's native confirm() in English.
 *
 * Kept apart from admin-panel.js (and free of globals) to be tested in Node.
 */

// Livewire puts the lazy load on the placeholder's root: x-intersect (lazy) or x-init (defer).
const LAZY_ATTRIBUTES = ['x-intersect', 'x-init'];

const skeletons = new WeakMap();

export function isLoadingWidget(element) {
    return Boolean(element?.matches?.('.ap-widget.is-loading'));
}

/** Show the widget's error state; false when it has none (not a lazy skeleton). */
export function showWidgetFailure(widget) {
    const template = widget?.querySelector('template[data-ap-widget-failed]');
    const body = widget?.querySelector('.ap-widget__body');

    if (!template || !body) {
        return false;
    }

    skeletons.set(widget, body.innerHTML);
    body.replaceChildren(template.content.cloneNode(true));
    widget.classList.remove('is-loading');
    widget.classList.add('is-failed');
    widget.removeAttribute('aria-busy');

    return true;
}

/** Back to the skeleton, then run Livewire's lazy load again (evaluate: Alpine.evaluate). */
export function retryWidget(widget, evaluate) {
    const body = widget?.querySelector('.ap-widget__body');

    if (!body || !skeletons.has(widget)) {
        return false;
    }

    body.innerHTML = skeletons.get(widget);
    skeletons.delete(widget);
    widget.classList.remove('is-failed');
    widget.classList.add('is-loading');
    widget.setAttribute('aria-busy', 'true');

    const expression = LAZY_ATTRIBUTES.map((name) => widget.getAttribute(name)).find((value) => value?.includes('__lazyLoad'));

    if (!expression) {
        return false;
    }

    evaluate(widget, expression);

    return true;
}

export function registerLivewireErrorHandling(Livewire, { onExpired, report = () => {} }) {
    Livewire.interceptRequest(({ onError }) => {
        onError(({ response, preventDefault }) => {
            if (response?.status === 419) {
                preventDefault();
                onExpired();
            }
        });
    });

    Livewire.interceptMessage(({ message, onError, onFailure }) => {
        const widget = message?.component?.el;

        // Only the request loading a skeleton; a loaded widget renders its own errors.
        if (!isLoadingWidget(widget)) {
            return;
        }

        onError(({ response, preventDefault }) => {
            // The card shows the error: no Livewire error modal over the dashboard.
            preventDefault();
            report(`Dashboard widget "${widget.id}" failed to load (HTTP ${response?.status}).`);
            showWidgetFailure(widget);
        });

        onFailure(({ error }) => {
            report(`Dashboard widget "${widget.id}" failed to load (${error?.message ?? 'network error'}).`);
            showWidgetFailure(widget);
        });
    });
}
