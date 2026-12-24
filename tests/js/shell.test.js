// The frame of the panel and the theme, without a browser.
import assert from 'node:assert/strict';
import { test } from 'node:test';

import { focusContent, lockScroll, registerNavGroups, shell } from '../../resources/js/shell.js';
import { applyTheme, resolveTheme } from '../../resources/js/theme.js';

function fakeStorage(initial = {}) {
    const items = new Map(Object.entries(initial));

    return {
        items,
        getItem: (key) => items.get(key) ?? null,
        setItem: (key, value) => items.set(key, String(value)),
    };
}

function fakeRoot() {
    const classes = new Set();

    return {
        dataset: {},
        style: {},
        classes,
        classList: {
            add: (name) => classes.add(name),
            remove: (name) => classes.delete(name),
            toggle: (name, on) => (on ? classes.add(name) : classes.delete(name)),
        },
    };
}

/** A window of the given width, as much of it as the shell touches. */
function fakeWindow({ wide = true, storage = fakeStorage(), root = fakeRoot() } = {}) {
    const listeners = [];
    const clicks = [];
    const timers = new Map();
    let lastTimer = 0;

    return {
        root,
        storage,
        clicks,
        setTimeout: (callback) => (timers.set(++lastTimer, callback), lastTimer),
        clearTimeout: (id) => timers.delete(id),
        runTimers() {
            const due = [...timers.values()];
            timers.clear();
            due.forEach((callback) => callback());
        },
        resize(toWide) {
            listeners.forEach((listener) => listener({ matches: toWide }));
        },
        localStorage: storage,
        getComputedStyle: () => ({ getPropertyValue: () => ' 1024px' }),
        matchMedia: () => ({
            matches: wide,
            addEventListener: (name, listener) => listeners.push(listener),
            removeEventListener: () => {},
        }),
        document: {
            documentElement: root,
            addEventListener: (name, listener) => clicks.push(listener),
            getElementById: () => null,
        },
    };
}

function started(window) {
    const state = shell(window);

    state.$nextTick = (callback) => callback();
    state.$refs = {};
    state.init();

    return state;
}

test('the theme is the choice of the person, or else the device', () => {
    assert.equal(resolveTheme('dark', false), 'dark');
    assert.equal(resolveTheme('light', true), 'light');
    assert.equal(resolveTheme(null, true), 'dark');
    assert.equal(resolveTheme('purple', false), 'light');
});

test('applying a theme marks the page, the switches and the bar of the browser', () => {
    const root = fakeRoot();
    const pressed = [];
    const meta = { content: '#123456', dataset: {} };
    const window = {
        getComputedStyle: () => ({ getPropertyValue: () => ' #101010' }),
        document: {
            documentElement: root,
            querySelector: () => meta,
            querySelectorAll: () => [{ setAttribute: (name, value) => pressed.push(value) }],
        },
    };

    applyTheme(window, 'dark');

    assert.equal(root.dataset.apTheme, 'dark');
    assert.equal(root.style.colorScheme, 'dark');
    assert.deepEqual(pressed, ['true']);
    assert.equal(meta.content, '#101010');

    // The app's own theme-color rules the light theme.
    applyTheme(window, 'light');
    assert.equal(meta.content, '#123456');
});

test('on a large screen the button tucks the menu away and remembers it', () => {
    const window = fakeWindow();
    const state = started(window);

    assert.equal(state.expanded, true);
    state.toggleSidebar();

    assert.equal(state.expanded, false);
    assert.equal(window.root.dataset.apSidebar, 'closed');
    assert.equal(window.storage.items.get('ap-sidebar'), 'closed');

    state.toggleSidebar();
    assert.equal(window.storage.items.get('ap-sidebar'), 'open');

    // Esc and a click on the page leave a large screen's menu alone.
    state.closeSidebar();
    assert.equal(state.expanded, true);
});

test('a page painted with the menu away starts that way', () => {
    const root = fakeRoot();
    root.dataset.apSidebar = 'closed';

    assert.equal(started(fakeWindow({ root })).expanded, false);
});

test('on a small screen the button opens a drawer, which closes when the screen grows', () => {
    const window = fakeWindow({ wide: false });
    const state = started(window);

    assert.equal(state.expanded, false);
    state.toggleSidebar();
    assert.equal(state.sidebarOpen, true);
    assert.equal(window.storage.items.has('ap-sidebar'), false);

    window.resize(true);
    assert.equal(state.sidebarOpen, false);
    assert.equal(state.wide, true);
});

test('a section of the menu opens, closes and is remembered', () => {
    const window = fakeWindow();
    const attributes = new Map([['aria-expanded', 'false']]);
    const button = {
        dataset: { apNavToggle: 'abc' },
        getAttribute: (name) => attributes.get(name),
        setAttribute: (name, value) => attributes.set(name, value),
    };

    registerNavGroups(window);
    const click = () => window.clicks[0]({ target: { closest: () => button } });

    click();
    assert.equal(attributes.get('aria-expanded'), 'true');
    assert.deepEqual(JSON.parse(window.storage.items.get('ap-nav-groups')), { abc: true });

    click();
    assert.deepEqual(JSON.parse(window.storage.items.get('ap-nav-groups')), { abc: false });
});

test('the page stays locked while any dialog is open', () => {
    const root = fakeRoot();
    const [first, second] = [{}, {}];

    lockScroll(root, first, true);
    lockScroll(root, second, true);
    lockScroll(root, first, false);
    assert.equal(root.classes.has('ap-locked'), true);

    lockScroll(root, second, false);
    assert.equal(root.classes.has('ap-locked'), false);
});

test('the content takes the focus, unless something else asked for it', () => {
    const body = {};
    let focused = 0;
    const main = { focus: () => focused++ };
    const window = (over = {}) => ({
        location: { hash: '' },
        document: { body, activeElement: body, getElementById: () => main, querySelector: () => null },
        ...over,
    });

    assert.equal(focusContent(window()), true);
    assert.equal(focused, 1);
    assert.equal(focusContent(window({ location: { hash: '#section' } })), false);
    assert.equal(focusContent(window({ document: { body, activeElement: {}, getElementById: () => main, querySelector: () => null } })), false);
    assert.equal(focusContent(window({ document: { body, activeElement: body, getElementById: () => main, querySelector: () => ({}) } })), false);
    assert.equal(focused, 1);
});

test('the menu animates only while the person opens or closes it', () => {
    for (const wide of [true, false]) {
        const window = fakeWindow({ wide });
        const state = started(window);
        const moving = () => window.root.classes.has('ap-sidebar-moving');

        assert.equal(moving(), false, 'nothing moves when the page opens');

        state.toggleSidebar();
        assert.equal(moving(), true);
        window.runTimers();
        assert.equal(moving(), false);

        state.toggleSidebar();
        assert.equal(moving(), true);
    }
});

test('a window that crosses the breakpoint, like a turned tablet, changes at once', () => {
    const window = fakeWindow({ wide: true });
    const state = started(window);

    state.toggleSidebar();
    window.resize(false);
    assert.equal(window.root.classes.has('ap-sidebar-moving'), false);

    window.resize(true);
    assert.equal(window.root.classes.has('ap-sidebar-moving'), false);
});
