/**
 * Light and dark. The layouts set data-ap-theme on <html> before the page is
 * painted (components/theme-script); this keeps it up to date: the switch in the
 * header (and in the user menu on phones), the device's preference until the
 * person chooses, other tabs and the color of the browser's bar.
 *
 * Kept apart from admin-panel.js (and free of globals) to be tested in Node.
 */

export const THEME_KEY = 'ap-theme';

export const THEME_CHANGED = 'ap:theme-changed';

/** The theme to show: the person's choice, or else the device's. */
export function resolveTheme(stored, prefersDark) {
    if (stored === 'light' || stored === 'dark') {
        return stored;
    }

    return prefersDark ? 'dark' : 'light';
}

function read(storage) {
    try {
        return storage?.getItem(THEME_KEY) ?? null;
    } catch {
        return null;
    }
}

/**
 * The browser's bar takes the color of the header. A theme-color of the app's
 * own (brand.app_icons) still rules the light theme.
 */
export function syncThemeColor(window, theme) {
    const { document } = window;
    let meta = document.querySelector('meta[name="theme-color"]');

    if (!meta) {
        meta = document.createElement('meta');
        meta.name = 'theme-color';
        meta.dataset.apOwn = '';
        document.head.append(meta);
    }

    if (meta.dataset.apLight === undefined) {
        meta.dataset.apLight = meta.dataset.apOwn === undefined ? meta.content : '';
    }

    const bar = window.getComputedStyle(document.documentElement).getPropertyValue('--ap-topbar-bg').trim();

    meta.content = theme === 'light' && meta.dataset.apLight ? meta.dataset.apLight : bar;
}

export function applyTheme(window, theme) {
    const { document } = window;
    const root = document.documentElement;

    root.dataset.apTheme = theme;
    root.style.colorScheme = theme;

    document.querySelectorAll('[data-ap-theme-toggle][aria-pressed]').forEach((button) => {
        button.setAttribute('aria-pressed', String(theme === 'dark'));
    });

    syncThemeColor(window, theme);
}

export function registerTheme(window) {
    const { document } = window;
    const root = document.documentElement;
    const media = window.matchMedia('(prefers-color-scheme: dark)');

    function storage() {
        try {
            return window.localStorage;
        } catch {
            return null;
        }
    }

    /** Applies the theme, fading from one to the other unless animations are off. */
    function change(theme) {
        const apply = () => {
            applyTheme(window, theme);
            window.dispatchEvent(new window.CustomEvent(THEME_CHANGED, { detail: { theme } }));
        };

        if (theme === root.dataset.apTheme || !document.startViewTransition || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            apply();

            return;
        }

        root.classList.add('ap-theme-fade');
        document.startViewTransition(apply).finished.finally(() => root.classList.remove('ap-theme-fade'));
    }

    document.addEventListener('click', (event) => {
        if (!event.target.closest?.('[data-ap-theme-toggle]')) {
            return;
        }

        const theme = root.dataset.apTheme === 'dark' ? 'light' : 'dark';

        try {
            storage()?.setItem(THEME_KEY, theme);
        } catch {
            // Private browsing: the choice lasts while the page does.
        }

        change(theme);
    });

    // Pages without a theme (dark mode turned off) stay as they are.
    if (!root.dataset.apTheme) {
        return;
    }

    media.addEventListener?.('change', () => {
        if (read(storage()) === null) {
            change(resolveTheme(null, media.matches));
        }
    });

    window.addEventListener('storage', (event) => {
        if (event.key === THEME_KEY) {
            change(resolveTheme(event.newValue, media.matches));
        }
    });

    applyTheme(window, root.dataset.apTheme);
    // Again once the stylesheet is surely there, for the color of the bar.
    window.addEventListener('load', () => syncThemeColor(window, root.dataset.apTheme));
}
