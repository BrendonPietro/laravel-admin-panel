/**
 * The session of an open panel.
 *
 * - While the page is visible it renews the session every few minutes, and
 *   again when the person comes back to the tab.
 * - Before anything is sent from a page that sat for longer than that (and
 *   before every form post), it renews first, so that the request goes with a
 *   live session and its CSRF token.
 * - A request refused for a lost session (419, 401 or a redirect to the sign-in
 *   screen) is sent once more after renewing. It was refused before doing
 *   anything, so sending it again is safe.
 * - Only when the person really has to sign in again is nothing sent, and the
 *   page stays as it is, with what was typed.
 *
 * The layout says where and how often in <meta name="ap-session">.
 * Kept apart from admin-panel.js (and free of globals) to be tested in Node.
 */

const LOOKING = ['visibilitychange', 'pageshow', 'focus', 'online'];

// Coming back to a tab renews again only after this long.
const JUST_RENEWED = 30_000;

export class SessionEnded extends Error {
    constructor() {
        super('The session ended: the person has to sign in again.');
        this.name = 'SessionEnded';
    }
}

/** Where and how often, from the page; null on pages that don't keep a session. */
export function sessionSettings(document) {
    const meta = document.querySelector('meta[name="ap-session"]');

    if (!meta) {
        return null;
    }

    return {
        url: meta.getAttribute('content'),
        login: meta.getAttribute('data-login'),
        logout: meta.getAttribute('data-logout'),
        every: Number(meta.getAttribute('data-every')) * 1000,
    };
}

export function createSessionKeeper(window, settings, { onEnded = () => {}, onRestored = () => {}, now = () => Date.now() } = {}) {
    const { document, location } = window;
    const send = window.fetch.bind(window);
    const pathOf = (url) => new URL(url, location.href).pathname;
    let renewedAt = now();
    let renewing = null;
    let ended = false;

    /** The token of the renewed session, wherever the page keeps the old one. */
    function useToken(token) {
        document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', token);
        document.querySelectorAll('input[name="_token"]').forEach((input) => {
            input.value = token;
        });
        document.querySelectorAll('[data-csrf]').forEach((element) => element.setAttribute('data-csrf', token));

        if (window.livewireScriptConfig) {
            window.livewireScriptConfig.csrf = token;
        }
    }

    const token = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

    function end() {
        if (!ended) {
            ended = true;
            onEnded();
        }
    }

    /** 'ok', 'ended' (sign in again) or 'unknown' (offline, a server error). */
    function renew() {
        renewing ??= send(settings.url, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            cache: 'no-store',
        })
            .then(async (response) => {
                if (response.status === 401) {
                    end();

                    return 'ended';
                }

                const body = response.ok && !response.redirected ? await response.json() : null;

                if (!body?.token) {
                    return 'unknown';
                }

                useToken(body.token);
                renewedAt = now();

                if (ended) {
                    ended = false;
                    onRestored();
                }

                return 'ok';
            })
            .catch(() => 'unknown')
            .finally(() => {
                renewing = null;
            });

        return renewing;
    }

    const stale = () => ended || now() - renewedAt > settings.every;

    /** The same request with the current token, in its header and in its body. */
    function withToken(options) {
        const headers = new window.Headers(options.headers ?? {});

        if (headers.has('X-CSRF-TOKEN')) {
            headers.set('X-CSRF-TOKEN', token());
        }

        let { body } = options;

        if (typeof body === 'string' && body.startsWith('{') && body.includes('"_token"')) {
            body = JSON.stringify({ ...JSON.parse(body), _token: token() });
        } else if (body?.has?.('_token')) {
            body.set('_token', token());
        }

        return { ...options, headers, body };
    }

    function guarded(input, options) {
        const method = String(options.method ?? 'GET').toUpperCase();

        if (typeof input !== 'string' && !(input instanceof URL)) {
            return false;
        }

        return method !== 'GET' && method !== 'HEAD' && new URL(input, location.href).origin === location.origin;
    }

    function lost(response) {
        return response.status === 419 || response.status === 401 || (response.redirected && pathOf(response.url) === pathOf(settings.login));
    }

    async function fetch(input, options = {}) {
        if (!guarded(input, options)) {
            return send(input, options);
        }

        if (stale()) {
            if ((await renew()) === 'ended') {
                throw new SessionEnded();
            }

            options = withToken(options);
        }

        const response = await send(input, options);

        if (!lost(response)) {
            return response;
        }

        const state = await renew();

        if (state === 'ended') {
            throw new SessionEnded();
        }

        return state === 'ok' ? send(input, withToken(options)) : response;
    }

    // Form posts that the browser sends by itself (not those Livewire or Alpine
    // take over, which have prevented it by the time it gets here).
    const cleared = new WeakSet();

    function submit(event) {
        const form = event.target;

        // The second time round, after renewing, it goes.
        if (event.defaultPrevented || form?.method !== 'post' || cleared.delete(form)) {
            return;
        }

        const action = new URL(event.submitter?.getAttribute('formaction') ?? form.getAttribute('action') ?? location.href, location.href);

        if (action.origin !== location.origin) {
            return;
        }

        event.preventDefault();

        const { submitter } = event;

        renew().then((state) => {
            // Signing out without a session: there is nothing left to do but leave.
            if (state === 'ended' && action.pathname === pathOf(settings.logout)) {
                location.assign(settings.login);

                return;
            }

            if (state === 'ended') {
                return;
            }

            cleared.add(form);
            form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
        });
    }

    function look() {
        // At once after a sign-in on another tab; otherwise not over and over.
        if (document.visibilityState === 'visible' && (ended || now() - renewedAt > JUST_RENEWED)) {
            renew();
        }
    }

    function start() {
        window.fetch = fetch;
        window.addEventListener('submit', submit);
        LOOKING.forEach((name) => (name === 'visibilitychange' ? document : window).addEventListener(name, look));
        window.setInterval(() => {
            if (document.visibilityState === 'visible') {
                renew();
            }
        }, settings.every);
    }

    /** A form being sent again after renewing: it was already confirmed. */
    const resubmitting = (form) => cleared.has(form);

    return { start, renew, fetch, submit, resubmitting };
}
