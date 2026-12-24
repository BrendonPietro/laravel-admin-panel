// Run with: npm run test:js (Node's built-in test runner, no dependencies).
import assert from 'node:assert/strict';
import { test } from 'node:test';

import { registerLivewireErrorHandling, releaseAfterFailure, retryWidget, showWidgetFailure } from '../../resources/js/widgets.js';

const SKELETON = '<span class="ap-skeleton"></span><template data-ap-widget-failed>…</template>';

// The bits of a widget's DOM the script touches: the frame (section.ap-widget),
// its body and the error-state template the placeholder renders.
function fakeWidget({ loading = true, lazyAttribute = 'x-intersect' } = {}) {
    const classes = new Set(['ap-card', 'ap-widget', ...(loading ? ['is-loading'] : [])]);
    const attributes = new Map([['aria-busy', 'true']]);
    const body = {
        innerHTML: loading ? SKELETON : '<canvas></canvas>',
        replaceChildren(node) {
            this.innerHTML = node;
        },
    };
    const template = { content: { cloneNode: () => '<div role="alert">Could not load</div>' } };

    if (lazyAttribute) {
        attributes.set(lazyAttribute, "$wire.__lazyLoad('eyJtZW1v')");
    }

    return {
        id: 'ap-widget-sales',
        body,
        classes,
        classList: { add: (name) => classes.add(name), remove: (name) => classes.delete(name) },
        getAttribute: (name) => attributes.get(name) ?? null,
        setAttribute: (name, value) => attributes.set(name, String(value)),
        removeAttribute: (name) => attributes.delete(name),
        matches: (selector) => selector === '.ap-widget.is-loading' && classes.has('ap-widget') && classes.has('is-loading'),
        querySelector(selector) {
            if (selector === '.ap-widget__body') {
                return body;
            }

            return selector === 'template[data-ap-widget-failed]' && body.innerHTML.includes('data-ap-widget-failed') ? template : null;
        },
    };
}

// Keeps the interceptors registered with Livewire and plays one request through
// them, like Livewire 4 does for a failed (onError) or unsent (onFailure) one.
function fakeLivewire() {
    const requestInterceptors = [];
    const messageInterceptors = [];

    return {
        interceptRequest: (callback) => requestInterceptors.push(callback),
        interceptMessage: (callback) => messageInterceptors.push(callback),

        send(element, { status = null, networkError = null } = {}) {
            const onError = [];
            const onFailure = [];

            requestInterceptors.forEach((callback) => callback({ onError: (handler) => onError.push(handler) }));
            messageInterceptors.forEach((callback) => callback({
                message: { component: { el: element } },
                onError: (handler) => onError.push(handler),
                onFailure: (handler) => onFailure.push(handler),
            }));

            let prevented = false;

            if (networkError) {
                onFailure.forEach((handler) => handler({ error: networkError }));
            } else {
                onError.forEach((handler) => handler({ response: { status }, body: '', preventDefault: () => (prevented = true) }));
            }

            return { prevented };
        },
    };
}

function setUp() {
    const livewire = fakeLivewire();
    const calls = { expired: 0, reports: [] };

    registerLivewireErrorHandling(livewire, {
        onExpired: () => calls.expired++,
        report: (message) => calls.reports.push(message),
    });

    return { livewire, calls };
}

test('a lazy widget whose request fails shows its error state instead of the skeleton', () => {
    for (const status of [404, 500, 503]) {
        const { livewire, calls } = setUp();
        const widget = fakeWidget();

        const { prevented } = livewire.send(widget, { status });

        assert.equal(prevented, true, `no Livewire error modal for ${status}`);
        assert.equal(widget.body.innerHTML, '<div role="alert">Could not load</div>');
        assert.equal(widget.classes.has('is-loading'), false);
        assert.equal(widget.classes.has('is-failed'), true);
        assert.equal(widget.getAttribute('aria-busy'), null);
        assert.equal(calls.expired, 0);
        assert.match(calls.reports[0], new RegExp(`ap-widget-sales.*HTTP ${status}`));
    }
});

test('a network failure also shows the error state', () => {
    const { livewire, calls } = setUp();
    const widget = fakeWidget();

    livewire.send(widget, { networkError: new TypeError('Failed to fetch') });

    assert.equal(widget.classes.has('is-failed'), true);
    assert.match(calls.reports[0], /Failed to fetch/);
});

test('an expired session (419) opens the panel notice instead of the native confirm', () => {
    const { livewire, calls } = setUp();
    const widget = fakeWidget();

    const { prevented } = livewire.send(widget, { status: 419 });

    assert.equal(prevented, true);
    assert.equal(calls.expired, 1);
    assert.equal(widget.classes.has('is-failed'), true);

    // Any other component too, e.g. a table.
    const table = { matches: () => false };

    assert.equal(livewire.send(table, { status: 419 }).prevented, true);
    assert.equal(calls.expired, 2);
});

test('other components and loaded widgets keep Livewire’s handling', () => {
    const { livewire, calls } = setUp();
    const loaded = fakeWidget({ loading: false });

    assert.equal(livewire.send(loaded, { status: 500 }).prevented, false);
    assert.equal(loaded.body.innerHTML, '<canvas></canvas>');
    assert.equal(livewire.send({ matches: () => false }, { status: 404 }).prevented, false);
    assert.equal(livewire.send(null, { status: 500 }).prevented, false);
    assert.deepEqual(calls.reports, []);
});

test('try again puts the skeleton back and repeats Livewire’s lazy load', () => {
    for (const lazyAttribute of ['x-intersect', 'x-init']) {
        const widget = fakeWidget({ lazyAttribute });
        const evaluated = [];

        assert.equal(retryWidget(widget, () => evaluated.push('too early')), false, 'nothing failed yet');
        assert.equal(showWidgetFailure(widget), true);
        assert.equal(retryWidget(widget, (element, expression) => evaluated.push([element.id, expression])), true);

        assert.equal(widget.body.innerHTML, SKELETON);
        assert.equal(widget.classes.has('is-loading'), true);
        assert.equal(widget.classes.has('is-failed'), false);
        assert.equal(widget.getAttribute('aria-busy'), 'true');
        assert.deepEqual(evaluated, [['ap-widget-sales', "$wire.__lazyLoad('eyJtZW1v')"]]);
    }
});

test('a widget without an error template is left alone', () => {
    const widget = fakeWidget({ loading: false });

    assert.equal(showWidgetFailure(widget), false);
    assert.equal(widget.body.innerHTML, '<canvas></canvas>');
});

test('a failed request gives back only what was enabled when the person acted', () => {
    const save = { disabled: false, closest: (selector) => (selector === 'form' ? form : save) };
    const locked = { disabled: true };
    const form = { querySelectorAll: () => [save, locked] };
    const listeners = {};
    const hooks = {};
    const document = { addEventListener: (name, listener) => (listeners[name] = listener) };
    const Livewire = { interceptMessage: (callback) => callback({ onSuccess: (fn) => (hooks.success = fn), onFailure: (fn) => (hooks.failure = fn) }) };

    releaseAfterFailure(document, Livewire, (callback) => callback());
    listeners.submit({ target: save });
    save.disabled = true;
    hooks.failure();

    assert.equal(save.disabled, false);
    assert.equal(locked.disabled, true);

    // After a request that worked, what it rendered stands.
    listeners.submit({ target: save });
    hooks.success();
    save.disabled = true;
    hooks.failure();
    assert.equal(save.disabled, true);
});
