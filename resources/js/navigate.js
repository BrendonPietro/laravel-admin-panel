/**
 * Changing screens without reloading the page (admin-panel.navigate, off by
 * default). The menu's links carry wire:navigate; this sends the panel's other
 * links, and the redirects of Livewire components, the same way, and keeps what
 * a page load used to take care of: the theme and the menu as they were, where
 * the keyboard starts and what a screen reader hears.
 *
 * The layout says so in <meta name="ap-navigate">. Kept apart from
 * admin-panel.js (and free of globals) to be tested in Node.
 */

import { focusContent } from './shell.js';
import { applyTheme } from './theme.js';

const MENU = '.ap-sidebar__nav';

const ANNOUNCER = 'ap-announcer';

/** What the layout says, or null when the option is off. */
export function navigateSettings(document) {
    const meta = document.querySelector('meta[name="ap-navigate"]');

    if (!meta) {
        return null;
    }

    let except = [];

    try {
        except = JSON.parse(meta.getAttribute('data-except')) || [];
    } catch {
        // Nothing usable: only what is marked on the page loads normally.
    }

    return { path: meta.getAttribute('content'), except, version: meta.getAttribute('data-version') ?? '' };
}

const literal = (text) => text.replace(/[.+?^${}()|[\]\\]/g, '\\$&');

// Like Laravel's Str::is: * stands for anything.
const matches = (pattern, text) => new RegExp(`^${pattern.split('*').map(literal).join('.*')}$`).test(text);

/** Whether an address is a screen of the panel, shown without a reload. */
export function staysOnPage(address, settings, location) {
    let url;

    try {
        url = new URL(address, location.href);
    } catch {
        return false;
    }

    if (url.origin !== location.origin) {
        return false;
    }

    const home = settings.path.replace(/\/+$/, '');

    if (url.pathname !== home && !url.pathname.startsWith(`${home}/`)) {
        return false;
    }

    const path = url.pathname.slice(home.length).replace(/^\/+|\/+$/g, '');

    return !settings.except.some((pattern) => matches(pattern, path));
}

/**
 * The address a click may follow without a reload, or null to leave the click
 * to whoever it belongs: the browser, Livewire or the page's own script.
 */
export function linkToFollow(event, settings, location) {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return null;
    }

    const link = event.target.closest?.('a[href]');

    // data-ap-reload, on the link or around it: the app's way of saying "load this one".
    if (!link || link.closest('[data-ap-reload]') || link.hasAttribute('download')) {
        return null;
    }

    const target = (link.getAttribute('target') ?? '').toLowerCase();

    if (target && target !== '_self') {
        return null;
    }

    // Livewire follows its own.
    if ([...link.attributes].some(({ name }) => name.startsWith('wire:navigate'))) {
        return null;
    }

    const href = link.getAttribute('href');

    if (href === '' || href.startsWith('#')) {
        return null;
    }

    const url = new URL(href, location.href);

    // A jump inside the page.
    if (url.hash && url.pathname === location.pathname && url.search === location.search) {
        return null;
    }

    return staysOnPage(url.href, settings, location) ? url.href : null;
}

/** Brings the current page's entry into sight, moving only the menu. */
export function keepCurrentInView(menu) {
    const current = menu?.querySelector('[aria-current="page"]');

    if (!current) {
        return;
    }

    const box = menu.getBoundingClientRect();
    const row = current.getBoundingClientRect();

    if (row.top < box.top || row.bottom > box.bottom) {
        menu.scrollTop += row.top - box.top - (box.height - row.height) / 2;
    }
}

/**
 * What the next screen must keep of this one. The section of the current page
 * opened by itself, so it is not kept: on the next screen it is as the person
 * left it (a choice made by hand is stored, and the menu applies it). Items with
 * children have no stored choice: `opened` keeps, from screen to screen, the
 * ones the person opened.
 */
export function rememberPage(document, opened = new Set()) {
    const { dataset } = document.documentElement;

    document.querySelectorAll('.ap-nav__item > [x-data] > button.ap-nav__link').forEach((button) => {
        const name = button.textContent.trim();

        if (button.getAttribute('aria-expanded') !== 'true') {
            opened.delete(name);
        } else if (!button.classList.contains('is-active')) {
            opened.add(name);
        }
    });

    return {
        theme: dataset.apTheme,
        sidebar: dataset.apSidebar,
        scroll: document.querySelector(MENU)?.scrollTop ?? 0,
        groups: [...document.querySelectorAll('[data-ap-nav-toggle][aria-expanded="true"]:not([data-ap-current])')].map((button) => button.dataset.apNavToggle),
        submenus: [...opened],
    };
}

/**
 * On the new screen, before it is painted: Livewire brought the server's <html>
 * and menu, without what the person had done to them.
 */
export function restorePage(window, page) {
    const { document } = window;
    const root = document.documentElement;

    if (page.sidebar) {
        root.dataset.apSidebar = page.sidebar;
    }

    if (page.theme) {
        applyTheme(window, page.theme);
    }

    // The sections the person had open stay so; the current page's one is already open.
    document.querySelectorAll('[data-ap-nav-toggle]').forEach((button) => {
        if (page.groups.includes(button.dataset.apNavToggle)) {
            button.setAttribute('aria-expanded', 'true');
        }
    });

    // Before Alpine starts them.
    document.querySelectorAll('.ap-nav__item > [x-data] > button.ap-nav__link').forEach((button) => {
        if (page.submenus.includes(button.textContent.trim())) {
            button.parentElement.setAttribute('x-data', '{ open: true }');
            button.parentElement.querySelector('.ap-nav__sublist')?.removeAttribute('x-cloak');
        }
    });

    const menu = document.querySelector(MENU);

    if (menu) {
        menu.scrollTop = page.scroll;
        keepCurrentInView(menu);
    }
}

// Outside <body>, which is replaced: a live region has to be there before its text changes.
function announcer(document) {
    let region = document.getElementById(ANNOUNCER);

    if (!region) {
        region = document.createElement('div');
        region.id = ANNOUNCER;
        region.className = 'ap-sr-only';
        region.setAttribute('aria-live', 'polite');
        region.setAttribute('aria-atomic', 'true');
        document.documentElement.append(region);
    }

    return region;
}

export function registerNavigation(window, settings) {
    const { document, location } = window;
    const opened = new Set();
    let page = null;

    const announce = () => {
        const region = announcer(document);

        region.textContent = '';
        window.setTimeout(() => {
            region.textContent = document.title;
        }, 100);
    };

    // After the page's own handlers, so that one that keeps the click has said so.
    document.addEventListener('click', (event) => {
        const url = window.Livewire?.navigate ? linkToFollow(event, settings, location) : null;

        if (url) {
            event.preventDefault();
            window.Livewire.navigate(url);
        }
    });

    // Back and forward load the page: Livewire's copy of it would show old records.
    document.addEventListener('livewire:navigate', (event) => {
        if (event.detail?.history) {
            event.preventDefault();
            location.reload();
        }
    });

    document.addEventListener('livewire:navigating', (event) => {
        page = rememberPage(document, opened);
        announcer(document);
        event.detail?.onSwap?.(() => restorePage(window, page));
    });

    document.addEventListener('livewire:navigated', () => {
        // Also fired once when the page first loads.
        if (page === null) {
            return;
        }

        page = null;

        const next = navigateSettings(document);

        // Not a screen of the panel (the sign-in one, a file, an error of the app's
        // own) or a new release: load it as the browser would.
        if (!next || next.version !== settings.version) {
            location.reload();

            return;
        }

        focusContent(window);
        announce();
    });
}

/** A component's redirect after saving, to a screen of the panel, doesn't reload either. */
export function navigateRedirects(window, Livewire, settings) {
    const { location } = window;

    Livewire.interceptRequest(({ onRedirect }) => {
        onRedirect(({ url, preventDefault }) => {
            // To the same address it loads, or "back" would need two presses.
            if (staysOnPage(url, settings, location) && new URL(url, location.href).href !== location.href) {
                preventDefault();
                window.Livewire.navigate(url);
            }
        });
    });
}
