// Changing screens without a reload, without a browser.
import assert from 'node:assert/strict';
import { test } from 'node:test';

import {
    keepCurrentInView,
    linkToFollow,
    navigateRedirects,
    navigateSettings,
    registerNavigation,
    rememberPage,
    restorePage,
    staysOnPage,
} from '../../resources/js/navigate.js';

const location = new URL('https://shop.test/admin/orders?page=2');
const settings = { path: '/admin', except: ['login', 'exports/*/download', 'orders/*/ticket'], version: 'a1' };

/** A link with the given attributes; `inside` says which selectors it sits in. */
function link(attributes, { inside = [] } = {}) {
    const element = {
        attributes: Object.entries(attributes).map(([name, value]) => ({ name, value })),
        getAttribute: (name) => attributes[name] ?? null,
        hasAttribute: (name) => name in attributes,
        closest: (selector) => (selector === 'a[href]' ? element : inside.includes(selector) ? {} : null),
    };

    return element;
}

const click = (target, extra = {}) => ({ target, button: 0, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; }, ...extra });

test('the settings come from the layout, and only from it', () => {
    const meta = { getAttribute: (name) => ({ content: '/admin', 'data-except': '["login"]', 'data-version': 'a1' })[name] ?? null };

    assert.deepEqual(navigateSettings({ querySelector: () => meta }), { path: '/admin', except: ['login'], version: 'a1' });
    assert.equal(navigateSettings({ querySelector: () => null }), null);
    assert.deepEqual(navigateSettings({ querySelector: () => ({ getAttribute: () => null }) }), { path: null, except: [], version: '' });
});

test('screens of the panel stay on the page; everything else loads', () => {
    for (const address of ['/admin', '/admin/orders/3/edit', 'https://shop.test/admin/orders?search=ana', '/admin/settings#brand']) {
        assert.equal(staysOnPage(address, settings, location), true, address);
    }

    for (const address of ['/', '/administration', '/admin/login', '/admin/exports/9/download', '/admin/orders/3/ticket?copy=1', 'https://wa.me/5519', 'mailto:ana@shop.test', 'http://[']) {
        assert.equal(staysOnPage(address, settings, location), false, address);
    }
});

test('a panel at the root of the site covers its pages', () => {
    assert.equal(staysOnPage('/orders', { path: '/', except: [] }, location), true);
});

test('a plain click on a panel link is followed without a reload', () => {
    assert.equal(linkToFollow(click(link({ href: '/admin/orders/3' })), settings, location), 'https://shop.test/admin/orders/3');
    assert.equal(linkToFollow(click(link({ href: '?page=3', target: '_self' })), settings, location), 'https://shop.test/admin/orders?page=3');
});

test('every other click keeps its owner', () => {
    const plain = () => link({ href: '/admin/orders/3' });
    const left = [
        click(plain(), { button: 1 }),
        click(plain(), { ctrlKey: true }),
        click(plain(), { metaKey: true }),
        click(plain(), { shiftKey: true }),
        click(plain(), { altKey: true }),
        click(plain(), { defaultPrevented: true }),
        click(link({ href: '/admin/orders/3', target: '_blank' })),
        click(link({ href: '/admin/reports', download: '' })),
        click(link({ href: '/admin/reports' }, { inside: ['[data-ap-reload]'] })),
        click(link({ href: '/admin/orders', 'wire:navigate.hover': '' })),
        click(link({ href: '#ap-main' })),
        click(link({ href: '' })),
        click(link({ href: '/admin/orders?page=2#totals' })),
        click(link({ href: '/' })),
        click({ closest: () => null }),
    ];

    for (const event of left) {
        assert.equal(linkToFollow(event, settings, location), null, JSON.stringify(event.target.attributes ?? null));
    }
});

/** A window with the listeners it is given, and Livewire. */
function page({ meta = { content: '/admin', 'data-except': '[]', 'data-version': 'a1' }, title = 'Orders · Shop' } = {}) {
    const listeners = {};
    const region = { attributes: {}, setAttribute(name, value) { this.attributes[name] = value; }, textContent: '' };
    const state = { navigated: [], reloads: 0, appended: null, meta };
    const main = { focus() { state.focused = true; } };
    const document = {
        title,
        body: {},
        activeElement: null,
        documentElement: { dataset: {}, style: {}, append: (element) => { state.appended = element; } },
        addEventListener: (name, listener) => (listeners[name] ??= []).push(listener),
        querySelector: (selector) => (selector === 'meta[name="ap-navigate"]' && state.meta ? { getAttribute: (name) => state.meta[name] } : null),
        querySelectorAll: () => [],
        getElementById: (id) => (id === 'ap-main' ? main : state.appended),
        createElement: () => region,
    };
    const window = {
        document,
        location: Object.assign(new URL('https://shop.test/admin/orders'), { reload: () => { state.reloads += 1; } }),
        Livewire: { navigate: (url) => state.navigated.push(url) },
        setTimeout: (callback) => callback(),
    };
    const emit = (name, event = {}) => (listeners[name] ?? []).forEach((listener) => listener(event));

    return { window, document, state, region, emit };
}

test('the panel goes to the link itself', () => {
    const { window, emit, state } = page();

    registerNavigation(window, { path: '/admin', except: [], version: 'a1' });

    const event = click(link({ href: '/admin/products' }));

    emit('click', event);

    assert.deepEqual(state.navigated, ['https://shop.test/admin/products']);
    assert.equal(event.defaultPrevented, true);
});

test('back and forward load the page', () => {
    const { window, emit, state } = page();

    registerNavigation(window, settings);

    const history = { detail: { history: true }, preventDefault() { this.stopped = true; } };
    const forward = { detail: { history: false }, preventDefault() { this.stopped = true; } };

    emit('livewire:navigate', history);
    emit('livewire:navigate', forward);

    assert.equal(history.stopped, true);
    assert.equal(forward.stopped, undefined);
    assert.equal(state.reloads, 1);
});

test('a new screen is announced and takes the focus; one that is not the panel\'s is loaded', () => {
    const { window, emit, state, region } = page();

    registerNavigation(window, settings);

    // The first load fires it too: nothing to do.
    emit('livewire:navigated');
    assert.equal(state.focused, undefined);

    emit('livewire:navigating', { detail: { onSwap: () => {} } });
    emit('livewire:navigated');

    assert.equal(state.focused, true);
    assert.equal(region.textContent, 'Orders · Shop');
    assert.equal(region.attributes['aria-live'], 'polite');
    assert.equal(state.reloads, 0);

    // The sign-in screen (the session ended) has no mark; a new release has another version.
    for (const meta of [null, { content: '/admin', 'data-except': '[]', 'data-version': 'b2' }]) {
        state.meta = meta;
        emit('livewire:navigating', { detail: { onSwap: () => {} } });
        emit('livewire:navigated');
    }

    assert.equal(state.reloads, 2);
});

test('redirects to the panel don\'t reload; files, other places and the same page do', () => {
    const { window, state } = page();
    let intercept;

    navigateRedirects(window, { interceptRequest: (callback) => callback({ onRedirect: (handler) => { intercept = handler; } }) }, settings);

    const redirect = (url) => {
        let prevented = false;
        intercept({ url, preventDefault: () => { prevented = true; } });

        return prevented;
    };

    assert.equal(redirect('https://shop.test/admin/products/3'), true);
    assert.equal(redirect('https://shop.test/admin/orders'), false);
    assert.equal(redirect('https://shop.test/admin/login'), false);
    assert.equal(redirect('https://elsewhere.test/admin'), false);
    assert.deepEqual(state.navigated, ['https://shop.test/admin/products/3']);
});

/** The menu, 500px tall, and the current entry at `top`. */
function menu(top, scrollTop = 0) {
    const current = { getBoundingClientRect: () => ({ top, bottom: top + 40, height: 40 }) };

    return {
        scrollTop,
        querySelector: () => current,
        getBoundingClientRect: () => ({ top: 100, bottom: 600, height: 500 }),
    };
}

test('the current entry is brought into sight, only when it is out of it', () => {
    const below = menu(1300);
    const inside = menu(300, 50);
    const above = menu(20, 400);

    keepCurrentInView(below);
    keepCurrentInView(inside);
    keepCurrentInView(above);

    // To the middle of the menu.
    assert.equal(below.scrollTop, 970);
    assert.equal(inside.scrollTop, 50);
    assert.equal(above.scrollTop, 90);

    keepCurrentInView(null);
    keepCurrentInView({ querySelector: () => null });
});

test('the next screen keeps the theme, the tucked menu, its scroll and its open sections', () => {
    const nav = menu(300);
    const toggle = (key) => ({ dataset: { apNavToggle: key }, attributes: {}, setAttribute(name, value) { this.attributes[name] = value; } });
    const groups = [toggle('sales'), toggle('stock')];
    const root = { dataset: {}, style: {} };
    const document = {
        documentElement: root,
        head: { append() {} },
        querySelector: (selector) => (selector === '.ap-sidebar__nav' ? nav : { content: '', dataset: {} }),
        querySelectorAll: (selector) => (selector === '[data-ap-nav-toggle]' ? groups : []),
    };
    const window = { document, getComputedStyle: () => ({ getPropertyValue: () => '#fff' }) };

    restorePage(window, { theme: 'dark', sidebar: 'closed', scroll: 220, groups: ['stock'], submenus: [] });

    assert.equal(root.dataset.apTheme, 'dark');
    assert.equal(root.style.colorScheme, 'dark');
    assert.equal(root.dataset.apSidebar, 'closed');
    assert.equal(nav.scrollTop, 220);
    assert.deepEqual(groups.map((group) => group.attributes['aria-expanded']), [undefined, 'true']);
});

/** The menu's buttons as the page has them: sections and items with children. */
function menuWith({ groups = [], submenus = [] }) {
    const group = ({ key, open, current = false }) => ({ dataset: { apNavToggle: key }, open, current });
    const submenu = ({ name, open, current = false }) => ({
        textContent: `  ${name}  `,
        classList: { contains: (className) => className === 'is-active' && current },
        getAttribute: () => String(open),
    });

    return {
        documentElement: { dataset: {} },
        querySelector: () => null,
        querySelectorAll: (selector) => (selector.startsWith('[data-ap-nav-toggle]')
            ? groups.map(group).filter((button) => button.open && !(selector.includes(':not([data-ap-current])') && button.current))
            : submenus.map(submenu)),
    };
}

test('the section that opened only for the current page is not carried to the next screen', () => {
    const page = rememberPage(menuWith({ groups: [{ key: 'orders', open: true, current: true }, { key: 'stock', open: true }, { key: 'finance', open: false }] }));

    assert.deepEqual(page.groups, ['stock']);
});

test('items with children stay open only when the person opened them', () => {
    const opened = new Set();
    const remember = (submenus) => rememberPage(menuWith({ submenus }), opened).submenus;

    // Open by itself, for being the current one.
    assert.deepEqual(remember([{ name: 'Items', open: true, current: true }, { name: 'Reports', open: false }]), []);
    // Opened by hand.
    assert.deepEqual(remember([{ name: 'Items', open: false }, { name: 'Reports', open: true }]), ['Reports']);
    // Still the person's when its page becomes the current one, and after it.
    assert.deepEqual(remember([{ name: 'Reports', open: true, current: true }]), ['Reports']);
    assert.deepEqual(remember([{ name: 'Reports', open: true }]), ['Reports']);
    // Closed by hand.
    assert.deepEqual(remember([{ name: 'Reports', open: false, current: true }]), []);
});
