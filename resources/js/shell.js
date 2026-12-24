/**
 * The frame of the panel: the menu (a drawer on small screens, tucked away or
 * not on large ones), its sections, the lock of the page behind a dialog and
 * where the keyboard starts.
 *
 * Kept apart from admin-panel.js (and free of globals) to be tested in Node.
 */

export const SIDEBAR_KEY = 'ap-sidebar';

export const GROUPS_KEY = 'ap-nav-groups';

/** On <html> while the menu is being opened or closed: only then it animates. */
const MOVING = 'ap-sidebar-moving';

function remember(window, key, value) {
    try {
        window.localStorage.setItem(key, value);
    } catch {
        // Private browsing: it lasts while the page does.
    }
}

/** Alpine data of .ap-shell--header ("apShell"). */
export function shell(window) {
    const { document } = window;
    const root = document.documentElement;
    let media = null;
    let listener = null;
    let settling = null;

    const move = () => {
        root.classList.add(MOVING);
        window.clearTimeout(settling);
        // Longer than the slowest of the ways in and out.
        settling = window.setTimeout(() => root.classList.remove(MOVING), 400);
    };

    return {
        // The drawer, below the breakpoint.
        sidebarOpen: false,
        // Tucked away, from the breakpoint up.
        collapsed: root.dataset.apSidebar === 'closed',
        wide: true,

        init() {
            const breakpoint = window.getComputedStyle(root).getPropertyValue('--ap-sidebar-breakpoint').trim() || '1024px';

            media = window.matchMedia(`(min-width: ${breakpoint})`);
            this.wide = media.matches;
            listener = (event) => {
                this.wide = event.matches;
                window.clearTimeout(settling);
                root.classList.remove(MOVING);

                if (event.matches) {
                    this.sidebarOpen = false;
                }
            };
            media.addEventListener('change', listener);
        },

        destroy() {
            window.clearTimeout(settling);
            media?.removeEventListener('change', listener);
        },

        get expanded() {
            return this.wide ? !this.collapsed : this.sidebarOpen;
        },

        toggleSidebar() {
            if (this.wide) {
                this.tuck(!this.collapsed);
            } else if (this.sidebarOpen) {
                this.closeSidebar();
            } else {
                this.openSidebar();
            }
        },

        openSidebar() {
            if (this.wide) {
                this.tuck(false);

                return;
            }

            move();
            this.sidebarOpen = true;
            this.$nextTick(() => {
                const menu = document.getElementById('ap-sidebar');

                (menu?.querySelector('[aria-current="page"]') ?? menu?.querySelector('.ap-nav__link, .ap-nav__toggle'))?.focus();
            });
        },

        /** Closes the drawer (Esc, a click on the page); a large screen's menu stays. */
        closeSidebar() {
            if (!this.sidebarOpen) {
                return;
            }

            move();
            this.sidebarOpen = false;
            this.$nextTick(() => this.$refs.sidebarToggle?.focus());
        },

        tuck(collapsed) {
            move();
            this.collapsed = collapsed;
            root.dataset.apSidebar = collapsed ? 'closed' : 'open';
            remember(window, SIDEBAR_KEY, root.dataset.apSidebar);
        },
    };
}

/** Opens and closes the sections of the menu, and remembers them. */
export function registerNavGroups(window) {
    window.document.addEventListener('click', (event) => {
        const button = event.target.closest?.('[data-ap-nav-toggle]');

        if (!button) {
            return;
        }

        const open = button.getAttribute('aria-expanded') !== 'true';

        button.setAttribute('aria-expanded', String(open));

        let stored = {};

        try {
            stored = JSON.parse(window.localStorage.getItem(GROUPS_KEY)) || {};
        } catch {
            // Nothing usable remembered.
        }

        stored[button.dataset.apNavToggle] = open;
        remember(window, GROUPS_KEY, JSON.stringify(stored));
    });
}

const locks = new Set();

/**
 * While any dialog holds a lock, the page behind doesn't scroll. No padding is
 * added: the stylesheet keeps the space of the scrollbar.
 */
export function lockScroll(root, holder, locked) {
    if (locked) {
        locks.add(holder);
    } else {
        locks.delete(holder);
    }

    root.classList.toggle('ap-locked', locks.size > 0);
}

/**
 * The content takes the focus when the page opens, so that PageDown, space, Home
 * and End scroll it at once. Fields that ask for the focus keep it.
 */
export function focusContent(window) {
    const { document, location } = window;
    const main = document.getElementById('ap-main');

    if (!main || location.hash || document.querySelector('[autofocus]')) {
        return false;
    }

    if (document.activeElement && document.activeElement !== document.body) {
        return false;
    }

    main.focus({ preventScroll: true });

    return true;
}
